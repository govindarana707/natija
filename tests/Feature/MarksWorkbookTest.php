<?php

namespace Tests\Feature;

use App\Models\Mark;
use App\Models\MarksImport;
use App\Services\Spreadsheets\ImportCleanup;
use App\Services\Spreadsheets\MarksWorkbook;
use App\Services\Spreadsheets\SafeWorkbook;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use Tests\Support\MarksWorkflowTestCase;

class MarksWorkbookTest extends MarksWorkflowTestCase
{
    protected function finalizeRoster(): void
    {
        if ($this->name() === 'test_missing_rows_warn_partial_apply_and_cancellation_preserve_marks') {
            $student = $this->student('ST000002');
            DB::table('enrollments')->insertGetId($this->enrollmentRow($this->f['session'], $this->f['offering'], $this->f['cohort'], $student, $this->admin->id) + ['status' => 'Active']);
        }
        parent::finalizeRoster();
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function file(array $cells = []): UploadedFile
    {
        $bytes = app(MarksWorkbook::class)->template(auth()->id(), 1, $this->marksScope());
        $path = tempnam(sys_get_temp_dir(), 'natija_xlsx_');
        try {
            file_put_contents($path, $bytes);
            $book = (new Xlsx)->load($path);
            foreach ($cells as $cell => $value) {
                $book->getSheet(0)->setCellValueExplicit($cell, $value, is_bool($value) ? DataType::TYPE_BOOL : DataType::TYPE_STRING);
            }

            return UploadedFile::fake()->createWithContent('marks.xlsx', app(SafeWorkbook::class)->output($book));
        } finally {
            unlink($path);
        }
    }

    private function upload(UploadedFile $file, ?string $key = null): MarksImport
    {
        $role = auth()->user()->role === 'Admin' ? 'admin' : 'teacher';
        $this->post('/'.$role.'/marks-xlsx/upload', $this->marksScope() + ['request_key' => $key ?? (string) Str::uuid(), 'file' => $file])->assertRedirect();

        return MarksImport::latest('id')->firstOrFail();
    }

    public function test_blank_preserve_zero_absence_preview_atomic_apply_and_idempotency(): void
    {
        $this->post($this->marksUrl(), $this->draft(['theory_mark' => '10.00', 'practical_mark' => '2.00']))->assertRedirect();
        $file = $this->file(['C2' => '0', 'F2' => true]);
        $key = (string) Str::uuid();
        $import = $this->upload($file, $key);
        $this->assertSame('Validated', $import->status);
        $this->get('/staff/marks-imports/'.$import->id)->assertOk()->assertSee('Apply Marks');
        $this->assertSame('10.00', Mark::sole()->theory_mark);
        $this->post('/staff/marks-imports/'.$import->id.'/apply', ['confirmed' => 1])->assertRedirect();
        $entry = Mark::sole();
        $this->assertSame('0.00', $entry->theory_mark);
        $this->assertTrue($entry->practical_absent);
        $this->assertNull($entry->practical_mark);
        $revision = $entry->revision;
        $this->post('/staff/marks-imports/'.$import->id.'/apply', ['confirmed' => 1])->assertRedirect();
        $this->assertSame($revision, $entry->fresh()->revision);
        $this->assertNull(Mark::sole()->submitted_at);
        $this->post('/admin/marks-xlsx/upload', $this->marksScope() + ['request_key' => $key, 'file' => $file])->assertRedirect();
        $this->assertDatabaseCount('marks_imports', 1);
        $blank = $this->upload($this->file());
        $this->post('/staff/marks-imports/'.$blank->id.'/apply', ['confirmed' => 1])->assertRedirect();
        $this->assertSame('0.00', $entry->fresh()->theory_mark);
        $this->assertTrue($entry->fresh()->practical_absent);
    }

    public function test_duplicate_unknown_names_bounds_and_absence_errors_reject_all_rows(): void
    {
        foreach ([['A2' => 'ST999999'], ['B2' => 'Wrong name'], ['C2' => '76'], ['D2' => 'TRUE'], ['C2' => '0', 'D2' => true], ['A3' => 'ST000001', 'B3' => 'Synthetic Student']] as $changes) {
            $import = $this->upload($this->file($changes));
            $this->assertSame('Rejected', $import->status);
            $this->postJson('/staff/marks-imports/'.$import->id.'/apply', ['confirmed' => 1])->assertConflict();
        }
        $this->assertSame('Pending', Mark::sole()->status);
        $this->assertNull(Mark::sole()->author_id);
    }

    public function test_teacher_scope_staleness_submission_lock_audit_rollback_and_cleanup(): void
    {
        DB::table('academic_sessions')->where('id', $this->f['session'])->update(['status' => 'Active']);
        [$teacher,$assignment] = $this->assignedTeacher();
        $export = $this->get('/teacher/exports/students?assignment_id='.$assignment->id)->assertOk();
        $path = tempnam(sys_get_temp_dir(), 'natija_roster_export_');
        try {
            file_put_contents($path, $export->getContent());
            $book = (new Xlsx)->load($path);
            $rows = $book->getSheet(0)->toArray(null, false, false, false);
            $book->disconnectWorksheets();
            $this->assertSame(['Student ID', 'Name', 'Roll', 'Class', 'Section'], $rows[0]);
            $this->assertSame('ST000001', $rows[1][0]);
            $this->assertStringNotContainsString('2010-01-01', json_encode($rows));
        } finally {
            unlink($path);
        }

        $this->postJson('/teacher/marks-xlsx/template', array_replace($this->marksScope(), ['section_label' => 'UNASSIGNED']))->assertForbidden();
        $import = $this->upload($this->file(['C2' => '15']));
        DB::unprepared("CREATE TRIGGER reject_import_apply BEFORE INSERT ON audit_events FOR EACH ROW BEGIN IF NEW.action='marks.import_applied' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic import audit failure'; END IF; END");
        $this->postJson('/staff/marks-imports/'.$import->id.'/apply', ['confirmed' => 1])->assertStatus(500);
        $this->assertSame('Pending', Mark::sole()->status);
        $this->assertNull(Mark::sole()->author_id);
        $this->assertSame('Validated', $import->fresh()->status);
        DB::unprepared('DROP TRIGGER reject_import_apply');
        $this->post($this->marksUrl(true), $this->draft(['theory_mark' => '5.00']))->assertRedirect();
        $this->postJson('/staff/marks-imports/'.$import->id.'/apply', ['confirmed' => 1])->assertConflict();
        $fresh = $this->upload($this->file(['C2' => '20', 'E2' => '10']));
        $this->post('/staff/marks-imports/'.$fresh->id.'/apply', ['confirmed' => 1])->assertRedirect();
        $this->post($this->marksUrl(true), $this->transition('submit'))->assertRedirect();
        $this->postJson('/teacher/marks-xlsx/upload', $this->marksScope() + ['file' => $this->fileForSubmitted($import), 'request_key' => (string) Str::uuid()])->assertConflict();
        $this->postJson('/staff/marks-imports/'.$fresh->id.'/cancel', ['confirmed' => 1])->assertConflict();
        $assignment->forceFill(['ends_at' => now()->subSecond()])->save();
        $this->get('/staff/marks-imports/'.$import->id)->assertForbidden();
        $this->get('/teacher/exports/marks?exam_subject_id='.$this->f['examSubject'].'&section_label='.$this->f['cohort'])->assertForbidden();
        $this->travelTo($fresh->delete_after);
        app(ImportCleanup::class)->run();
        $this->assertNull($fresh->fresh()->private_path);
        $this->assertSame('Applied', $fresh->fresh()->status);
        $this->assertNotNull($fresh->fresh()->cleaned_at);
    }

    public function test_missing_rows_warn_partial_apply_and_cancellation_preserve_marks(): void
    {
        $partial = $this->upload($this->file(['A3' => '', 'B3' => '', 'C2' => '20']));
        $this->assertSame(1, $partial->outcome['missing_rows']);
        $this->post('/staff/marks-imports/'.$partial->id.'/apply', ['confirmed' => 1])->assertRedirect();
        $this->assertSame(1, Mark::where('status', 'Draft')->count());
        $cancel = $this->upload($this->file(['C2' => '25']));
        $this->post('/staff/marks-imports/'.$cancel->id.'/cancel', ['confirmed' => 1, 'reason' => 'Wrong file selected'])->assertRedirect();
        $this->assertSame('Cancelled', $cancel->fresh()->status);
        $this->postJson('/staff/marks-imports/'.$cancel->id.'/apply', ['confirmed' => 1])->assertConflict();
        $this->assertSame('20.00', Mark::where('status', 'Draft')->sole()->theory_mark);
        $this->assertDatabaseHas('audit_events', ['action' => 'marks.import_cancelled']);
        $locked = Mark::where('status', 'Draft')->sole();
        $this->post($this->marksUrl(), $this->draft(['mark_id' => $locked->id, 'expected_revision' => $locked->revision, 'theory_mark' => '20.00', 'practical_mark' => '10.00']))->assertRedirect()->assertSessionHasNoErrors();
        $this->post($this->marksUrl(), $this->transition('submit', ['rows' => [['mark_id' => $locked->id, 'expected_revision' => $locked->fresh()->revision]]]))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('Rejected', $this->upload($this->file(['C2' => '21', 'C3' => '30']))->status);
        $mixed = $this->upload($this->file(['C3' => '30']));
        $this->post('/staff/marks-imports/'.$mixed->id.'/apply', ['confirmed' => 1])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('Submitted', $locked->fresh()->status);
        $this->assertSame('20.00', $locked->fresh()->theory_mark);
        $this->assertSame('30.00', Mark::where('status', 'Draft')->sole()->theory_mark);
    }

    public function test_native_numeric_precision_is_not_silently_rounded(): void
    {
        $file = $this->file(['C2' => '0']);
        $path = tempnam(sys_get_temp_dir(), 'natija_numeric_');
        try {
            copy($file->getRealPath(), $path);
            $zip = new \ZipArchive;
            $zip->open($path);
            $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
            $xml = preg_replace('~<c\\b[^>]*r="C2"[^>]*>.*?</c>~s', '<c r="C2" t="n"><v>0.30000000000000004</v></c>', $xml, 1, $changed);
            $this->assertSame(1, $changed);
            $zip->addFromString('xl/worksheets/sheet1.xml', $xml);
            $zip->close();
            $import = $this->upload(UploadedFile::fake()->createWithContent('marks.xlsx', file_get_contents($path)));
        } finally {
            unlink($path);
        }
        $this->assertSame('Rejected', $import->status);
        $this->assertSame('Pending', Mark::sole()->status);
        $this->assertNull(Mark::sole()->author_id);
    }

    private function fileForSubmitted(MarksImport $import): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('marks.xlsx', Storage::disk('local')->get($import->private_path));
    }
}
