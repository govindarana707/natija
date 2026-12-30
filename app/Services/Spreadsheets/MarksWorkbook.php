<?php

namespace App\Services\Spreadsheets;

use App\Models\MarksImport;
use App\Services\Examinations\ExaminationMutation;
use App\Services\Marks\MarksEntryService;
use App\Services\Results\ExactArithmetic;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class MarksWorkbook
{
    public function __construct(private SafeWorkbook $xlsx, private MarksEntryService $marks) {}

    private function context($exam, $class, $subject, $sectionLabel, $config, $roster): array
    {
        $roster->load(['participant:id,student_id,identity_snapshot', 'participant.student:id,identity_revision']);
        abort_if($roster->count() > 1000, 422, 'Split this scope before exporting a 1000-row import template.');
        $students = [];
        foreach ($roster as $mark) {
            $p = $mark->participant;
            $students[$p->identity_snapshot['student_code']] = ['id' => $mark->id, 'name' => $p->identity_snapshot['full_name'], 'identity_revision' => $p->student->identity_revision, 'mark_revision' => $mark->revision];
        }
        $scope = ['exam_id' => $exam->id, 'class_id' => $class->class_id, 'exam_subject_id' => $subject->id, 'section_label' => $sectionLabel, 'expected_exam_revision' => $exam->revision, 'configuration_revision' => $class->configuration_revision, 'roster_revision' => $class->roster_revision, 'source_revision' => $class->source_revision];
        $headers = ['Student ID', 'Student Name'];
        foreach (['theory' => 'Theory', 'practical' => 'Practical'] as $component => $name) {
            if ($config[$component]['max'] !== null) {
                $headers[] = $name.' Marks';
                $headers[] = $name.' Absent';
            }
        }

        return ['metadata' => ['version' => SafeWorkbook::VERSION, 'scope' => $scope, 'roster_hash' => hash('sha256', ExactArithmetic::canonical($students)), 'configuration_hash' => hash('sha256', ExactArithmetic::canonical($config))], 'students' => $students, 'headers' => $headers];
    }

    public function template(int $actorId, int $version, array $scope): string
    {
        $context = $this->marks->withScope($actorId, $version, $scope, fn ($actor, $assignment, $exam, $class, $subject, $sectionLabel, $config, $roster) => $this->context($exam, $class, $subject, $sectionLabel, $config, $roster));
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('Marks');
        foreach ($context['headers'] as $c => $header) {
            $sheet->setCellValueExplicit([$c + 1, 1], $header, DataType::TYPE_STRING);
        }
        $r = 2;
        foreach ($context['students'] as $code => $row) {
            $sheet->setCellValueExplicit([1, $r], $code, DataType::TYPE_STRING);
            $sheet->setCellValueExplicit([2, $r], $row['name'], DataType::TYPE_STRING);
            $r++;
        }
        $sheet->freezePane('C2');
        $sheet->getStyle('1:1')->getFont()->setBold(true);
        $meta = $book->createSheet()->setTitle('_NATIJA');
        $meta->setCellValueExplicit('A1', 'Template', DataType::TYPE_STRING)->setCellValueExplicit('B1', SafeWorkbook::VERSION, DataType::TYPE_STRING);
        $meta->setCellValueExplicit('A2', 'Manifest', DataType::TYPE_STRING)->setCellValueExplicit('B2', Crypt::encryptString(ExactArithmetic::canonical($context['metadata'])), DataType::TYPE_STRING);
        $meta->setSheetState(Worksheet::SHEETSTATE_VERYHIDDEN);

        return $this->xlsx->output($book);
    }

    private function parse(string $path): array
    {
        $book = $this->xlsx->read($path);
        try {
            $meta = $book->getSheetByName('_NATIJA');
            try {
                $metadata = json_decode(Crypt::decryptString((string) $meta->getCell('B2')->getValue()), true, 32, JSON_THROW_ON_ERROR);
            } catch (\Throwable) {
                $this->xlsx->reject('Invalid template signature. Export a fresh template.');
            }
            if ($meta->getCell('B1')->getValue() !== SafeWorkbook::VERSION || ($metadata['version'] ?? null) !== SafeWorkbook::VERSION) {
                $this->xlsx->reject('Unsupported template version.');
            }
            $sheet = $book->getSheetByName('Marks');
            $columns = Coordinate::columnIndexFromString($sheet->getHighestDataColumn());
            $headers = [];
            for ($c = 1; $c <= $columns; $c++) {
                $headers[] = $sheet->getCell([$c, 1])->getValue();
            }
            $rows = [];
            for ($r = 2; $r <= $sheet->getHighestDataRow(); $r++) {
                $cells = [];
                for ($c = 1; $c <= $columns; $c++) {
                    $cell = $sheet->getCell([$c, $r]);
                    if ($cell->getDataType() === DataType::TYPE_FORMULA || ! is_scalar($cell->getValue()) && $cell->getValue() !== null) {
                        $this->xlsx->reject('Unsupported cell content.');
                    }
                    $cells[] = $cell->getValue();
                }
                if (array_filter($cells, fn ($v) => $v !== null && $v !== '') !== []) {
                    $rows[$r] = $cells;
                }
            }

            return compact('metadata', 'headers', 'rows');
        } finally {
            $book->disconnectWorksheets();
        }
    }

    private function validateRows(array $parsed, array $context, $config, $roster): array
    {
        if ($parsed['headers'] !== $context['headers'] || ! $parsed['rows']) {
            $this->xlsx->reject('Use the unmodified headers and at least one student row.');
        }
        $errors = [];
        $changes = [];
        $seen = [];
        foreach ($parsed['rows'] as $number => $cells) {
            $code = $cells[0] ?? null;
            if (! is_string($code) || isset($seen[$code]) || ! isset($context['students'][$code])) {
                $errors[] = ['row' => $number, 'message' => 'Duplicate, unknown or out-of-scope Student ID.'];
                if (is_string($code)) {
                    $seen[$code] = true;
                }

                continue;
            }
            $seen[$code] = true;
            $student = $context['students'][$code];
            $normalize = fn ($v) => is_string($v) ? preg_replace('/\s+/u', ' ', mb_strtolower(trim($v))) : null;
            if ($normalize($cells[1] ?? null) !== $normalize($student['name'])) {
                $errors[] = ['row' => $number, 'message' => 'Student name does not match the permanent ID.'];

                continue;
            }
            $row = ['mark_id' => $student['id'], 'expected_revision' => $student['mark_revision']];
            $column = 2;
            try {
                foreach (['theory', 'practical'] as $part) {
                    if ($config[$part]['max'] === null) {
                        continue;
                    }
                    $mark = $cells[$column++] ?? null;
                    $absent = $cells[$column++] ?? null;
                    if ($mark !== null && $mark !== '') {
                        if (is_bool($mark)) {
                            $this->xlsx->reject('Marks must be numeric.');
                        }
                        if (is_float($mark) && ! is_finite($mark)) {
                            $this->xlsx->reject('Marks must be finite plain decimals.');
                        }
                        $row[$part.'_mark'] = is_float($mark) ? json_encode($mark, JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR) : (string) $mark;
                    }
                    if ($absent !== null && $absent !== '') {
                        if (! is_bool($absent)) {
                            $this->xlsx->reject('Absence cells must be native Excel TRUE/FALSE values.');
                        }
                        $row[$part.'_absent'] = $absent;
                    }
                }
                // A template includes the whole section. Blank locked students are references only.
                if (count($row) === 2) {
                    continue;
                }
                $target = $roster->get($student['id']);
                $this->marks->valid(in_array($target->status, ['Pending', 'Draft', 'Returned'], true), 'This mark is locked.');
                $this->marks->values($row, $target, $config);
                $changes[] = $row;
            } catch (ValidationException $e) {
                $errors[] = ['row' => $number, 'message' => collect($e->errors())->flatten()->first()];
            }
        }

        return ['rows' => $changes, 'outcome' => ['supplied_rows' => count($parsed['rows']), 'missing_rows' => count(array_diff_key($context['students'], $seen)), 'errors' => $errors]];
    }

    public function upload(int $actorId, int $version, array $scope, UploadedFile $file, string $key): MarksImport
    {
        $this->marks->valid($file->isValid() && strtolower($file->getClientOriginalExtension()) === 'xlsx' && $file->getSize() > 0 && $file->getSize() <= 5000000, 'Upload a valid XLSX file, at most 5,000,000 bytes.');
        $checksum = hash_file('sha256', $file->getRealPath(), true);
        $parsed = null;
        $failure = null;
        try {
            $parsed = $this->parse($file->getRealPath());
        } catch (ValidationException $e) {
            $failure = collect($e->errors())->flatten()->first();
        }
        $path = null;
        try {
            return $this->marks->withScope($actorId, $version, $scope, function ($actor, $assignment, $exam, $class, $subject, $sectionLabel, $config, $roster) use ($scope, $file, $key, $checksum, $parsed, $failure, &$path) {
                $existing = MarksImport::where('requested_by', $actor->id)->where('request_key', $key)->lockForUpdate()->first();
                if ($existing) {
                    abort_unless($existing->exam_subject_id === $subject->id && $existing->section_label === $sectionLabel && hash_equals($existing->file_checksum, $checksum), 409, 'Import request key was already used.');

                    return $existing;
                }
                abort_unless($roster->contains(fn ($mark) => in_array($mark->status, ['Pending', 'Draft', 'Returned'], true)
                    && ($exam->status === 'Marks Entry' || $mark->correction_authorized_by)
                ), 409, 'No editable marks remain in this scope.');
                $context = $this->context($exam, $class, $subject, $sectionLabel, $config, $roster);
                $outcome = ['errors' => [['row' => 0, 'message' => $failure ?? 'Stale or mismatched template metadata.']], 'missing_rows' => $roster->count()];
                if ($parsed && ExactArithmetic::canonical($parsed['metadata']) === ExactArithmetic::canonical($context['metadata'])) {
                    try {
                        $outcome = $this->validateRows($parsed, $context, $config, $roster)['outcome'];
                    } catch (ValidationException $e) {
                        $outcome['errors'] = [['row' => 0, 'message' => collect($e->errors())->flatten()->first()]];
                    }
                }
                $applyScope = $scope;
                if (! $outcome['errors']) {
                    $path = 'marks-imports/'.Str::uuid().'.xlsx';
                    abort_unless(Storage::disk('local')->put($path, file_get_contents($file->getRealPath())), 503, 'Private upload storage unavailable.');
                }
                $import = MarksImport::forceCreate(['exam_subject_id' => $subject->id, 'section_label' => $sectionLabel, 'requested_by' => $actor->id, 'request_key' => $key, 'template_version' => SafeWorkbook::VERSION, 'expected_source_revision' => $class->source_revision, 'expected_configuration_revision' => $class->configuration_revision, 'expected_roster_revision' => $class->roster_revision, 'metadata_snapshot' => ['template' => $context['metadata'], 'apply_scope' => $applyScope], 'source_name' => substr(preg_replace('/[^A-Za-z0-9._-]/', '_', basename($file->getClientOriginalName())), 0, 255), 'file_checksum' => $checksum, 'size_bytes' => $file->getSize(), 'row_count' => count($parsed['rows'] ?? []), 'private_path' => $path, 'status' => $outcome['errors'] ? 'Rejected' : 'Validated', 'outcome' => $outcome, 'delete_after' => now()->addHours(23)]);
                app(ExaminationMutation::class)->audit($actor, 'marks.import_previewed', 'MarksImport', $import->id, ['status' => $import->status, 'rows' => $import->row_count, 'error_count' => count($outcome['errors']), 'checksum' => bin2hex($checksum)]);

                return $import;
            });
        } catch (\Throwable $e) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $e;
        }
    }

    public function apply(int $actorId, int $version, MarksImport $import, ?array $prepared = null): void
    {
        abort_unless($import->status === 'Validated' && $import->delete_after > now(), 409, 'Import is not available for apply.');
        $parsed = $prepared ?? $this->prepare($import);
        $scope = $import->metadata_snapshot['apply_scope'];
        $this->marks->withScope($actorId, $version, $scope, function ($actor, $assignment, $exam, $class, $subject, $sectionLabel, $config, $roster) use ($import, $scope, $parsed): void {
            $locked = MarksImport::whereKey($import->id)->lockForUpdate()->firstOrFail();
            abort_unless($locked->status === 'Validated' && $locked->delete_after > now() && $locked->exam_subject_id === $subject->id && $locked->section_label === $sectionLabel, 409);
            $context = $this->context($exam, $class, $subject, $sectionLabel, $config, $roster);
            $expected = $context['metadata'];
            abort_unless(ExactArithmetic::canonical($expected) === ExactArithmetic::canonical($import->metadata_snapshot['template']) && ExactArithmetic::canonical($parsed['metadata']) === ExactArithmetic::canonical($expected), 409, 'Stale template, roster, identity or draft.');
            $validated = $this->validateRows($parsed, $context, $config, $roster);
            $this->marks->valid(! $validated['outcome']['errors'], 'Import rows failed revalidation.');
            if ($validated['rows']) {
                $this->marks->save($actor->id, $actor->auth_version, $scope + ['action' => 'save', 'rows' => $validated['rows']]);
            }
            $locked->forceFill(['status' => 'Applied', 'applied_at' => now(), 'outcome' => $validated['outcome']])->save();
            app(ExaminationMutation::class)->audit($actor, 'marks.import_applied', 'MarksImport', $locked->id, ['exam_subject_id' => $subject->id, 'section_label' => $sectionLabel, 'changed_or_supplied_rows' => count($validated['rows'])]);
        });
    }

    public function prepare(MarksImport $import): array
    {
        return $this->parse($this->path($import));
    }

    public function path(MarksImport $import): string
    {
        abort_unless(is_string($import->private_path) && preg_match('~\Amarks-imports/[0-9a-f-]{36}\.xlsx\z~D', $import->private_path), 409, 'Private import artifact is unavailable.');
        $path = Storage::disk('local')->path($import->private_path);
        abort_unless(is_file($path) && hash_equals($import->file_checksum, hash_file('sha256', $path, true)), 409, 'Private artifact is missing or changed.');

        return $path;
    }
}
