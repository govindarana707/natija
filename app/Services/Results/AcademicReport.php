<?php

namespace App\Services\Results;

use App\Models\AcademicSession;
use App\Models\ExamClass;
use App\Models\Examination;
use App\Models\StudentResult;
use App\Models\User;
use App\Support\MarksDecimal;
use App\Support\SectionLabel;
use Illuminate\Support\Facades\Gate;

final class AcademicReport
{
    public function read(User $actor, array $filters): array
    {
        Gate::forUser($actor)->authorize('viewAny', StudentResult::class);
        $sessions = AcademicSession::orderByDesc('starts_on')->get(['id', 'label', 'status']);
        $session = isset($filters['session_id']) ? $sessions->find($filters['session_id'])
            : ($sessions->firstWhere('status', 'Active') ?? $sessions->first());
        abort_if(isset($filters['session_id']) && ! $session, 422);

        $exams = Examination::where('session_id', $session?->id)->orderByDesc('starts_on')->orderByDesc('id')->get(['id', 'name']);
        $exam = isset($filters['exam_id']) ? $exams->find($filters['exam_id']) : $exams->first();
        abort_if(isset($filters['exam_id']) && ! $exam, 422, 'Choose an examination in this session.');

        $classes = ExamClass::where('exam_id', $exam?->id)->where('session_id', $session?->id)
            ->whereIn('result_state', ['Verified', 'Published'])->whereNotNull('verified_at')
            ->whereColumn('verified_source_revision', 'source_revision')
            ->whereColumn('processed_source_revision', 'source_revision')
            ->with('schoolClass:id,name')->orderBy('class_id')->get();
        $scope = isset($filters['class_id']) ? $classes->where('class_id', (int) $filters['class_id']) : $classes;
        abort_if(isset($filters['class_id']) && $scope->isEmpty(), 422, 'Choose a current verified or published class.');
        // The Admin viewAny policy covers the whole examination. Check an explicit class once.
        if (isset($filters['class_id'])) {
            Gate::forUser($actor)->authorize('view', [StudentResult::class, $scope->first()]);
        }

        $section = SectionLabel::normalize($filters['section_label'] ?? '');
        $sections = [];
        $subjects = [];
        $scores = [];
        $roster = [];
        $results = StudentResult::whereIn('exam_class_id', $scope->modelKeys())
            ->whereIn('result_status', ['Pass', 'NG'])->orderBy('exam_class_id')
            ->orderBy('comparability_signature')->orderBy('rank_number')->orderBy('participant_id')
            ->select(['id', 'exam_class_id', 'document_snapshot', 'document_digest', 'comparability_signature'])->cursor();
        foreach ($results as $result) {
            $document = $result->document();
            $identity = $document['identity'];
            $label = $identity['section'] ?? '';
            if ($label !== '') {
                $sections[$label] = $label;
            }
            if ($section !== '' && $section !== $label) {
                continue;
            }
            $totals = $document['totals'];
            abort_unless(in_array($totals['result_status'], ['Pass', 'NG'], true) && $document['subjects'], 409);
            $roster[$result->exam_class_id][] = [
                'student' => $identity['full_name'], 'symbol' => $identity['symbol'], 'section' => $label,
                'status' => $totals['result_status'], 'gpa' => $totals['gpa_display'], 'total' => $totals['obtained_total'],
                'percent' => $totals['percentage_display'], 'rank' => $totals['rank_number'],
                'cohort' => bin2hex($result->comparability_signature),
            ];
            foreach ($document['subjects'] as $line) {
                abort_unless(in_array($line['result_status'], ['Pass', 'NG'], true) && $line['subject_obtained'] !== null, 409);
                $config = $line['configuration'];
                $id = $line['subject_id'];
                $subjects[$id] = $config['name_snapshot'].' ('.$config['code_snapshot'].')';
                if (isset($filters['subject_id']) && $id !== (int) $filters['subject_id']) {
                    continue;
                }
                // Separate different full marks so raw scores remain comparable.
                $key = $id.'|'.$line['subject_max'];
                $scores[$key] ??= ['subject' => $subjects[$id], 'maximum' => $line['subject_max'],
                    'count' => 0, 'passed' => 0, 'sum' => 0, 'high' => null, 'low' => null];
                $row = &$scores[$key];
                $score = MarksDecimal::cents($line['subject_obtained']);
                $row['count']++;
                $row['passed'] += (int) ($line['result_status'] === 'Pass');
                $row['sum'] += $score;
                $row['high'] = max($row['high'] ?? $score, $score);
                $row['low'] = min($row['low'] ?? $score, $score);
                unset($row);
            }
        }
        abort_if($section !== '' && ! isset($sections[$section]), 422, 'Choose a section in the selected class scope.');
        abort_if(isset($filters['subject_id']) && ! isset($subjects[$filters['subject_id']]), 422, 'Choose an applicable subject.');
        natcasesort($sections);
        natcasesort($subjects);
        $subjectRows = [];
        foreach ($scores as $score) {
            $subjectRows[] = [$score['subject'], $score['maximum'], $score['count'],
                ExactArithmetic::display((string) $score['sum'], (string) $score['count']),
                MarksDecimal::format($score['high']), MarksDecimal::format($score['low']),
                $this->rate($score['passed'], $score['count'])];
        }
        $classRows = [];
        $merit = [];
        $sources = [];
        foreach ($scope as $class) {
            $entries = $roster[$class->id] ?? [];
            if (! $entries) {
                continue;
            }
            $name = $class->schoolClass->name;
            $sources[$class->id] = $class->only(['result_generation', 'result_state', 'source_revision', 'revision']);
            $classRows[] = [$name, $class->result_state, ...$this->summary($entries)];
            $groups = [];
            foreach ($entries as $student) {
                if ($student['status'] !== 'Pass' || $student['rank'] === null) {
                    continue;
                }
                // Preserve class-wide Merge Sort ranks, including ties and gaps after filtering.
                $groups[$student['cohort']] ??= count($groups) + 1;
                $merit[] = [$name, $groups[$student['cohort']], $student['rank'], $student['symbol'],
                    $student['student'], $student['section'], $student['total'], $student['percent'], $student['gpa']];
            }
        }

        $summary = $this->summary(array_merge(...array_values($roster)));
        $scopeFilters = array_filter(['session_id' => $session?->id, 'exam_id' => $exam?->id, 'class_id' => $filters['class_id'] ?? null,
            'section_label' => $section, 'subject_id' => $filters['subject_id'] ?? null], fn ($value) => filled($value));
        $revision = hash('sha256', ExactArithmetic::canonical([$sources, $scopeFilters]));

        return compact('sessions', 'session', 'exams', 'exam', 'classes', 'sections', 'subjects', 'summary', 'classRows',
            'subjectRows', 'merit', 'sources', 'revision') + ['filters' => $scopeFilters];
    }

    private function rate(int $passed, int $total): ?string
    {
        return $total ? ExactArithmetic::display((string) ($passed * 10000), (string) $total).'%' : null;
    }

    private function summary(array $entries): array
    {
        $count = count($entries);
        $passed = 0;
        $sum = 0;
        $graded = 0;
        foreach ($entries as $entry) {
            $passed += (int) ($entry['status'] === 'Pass');
            if ($entry['gpa'] !== null) {
                $sum += MarksDecimal::cents($entry['gpa']);
                $graded++;
            }
        }

        return [$count, $passed, $count - $passed, $this->rate($passed, $count),
            $graded ? ExactArithmetic::display((string) $sum, (string) $graded) : null];
    }
}
