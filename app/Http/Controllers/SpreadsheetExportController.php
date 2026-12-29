<?php

namespace App\Http\Controllers;

use App\Authorization\AcademicRecordReads;
use App\Authorization\MarksAccess;
use App\Models\ExamClass;
use App\Models\MarksBatch;
use App\Models\SchoolProfile;
use App\Models\Student;
use App\Models\User;
use App\Services\Examinations\ExaminationMutation;
use App\Services\Spreadsheets\SafeWorkbook;
use App\Services\Students\TeacherRoster;
use App\Support\SectionLabel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class SpreadsheetExportController extends Controller
{
    public function download(Request $request, string $kind, SafeWorkbook $xlsx)
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        $rules = ['page' => ['sometimes', 'integer', 'min:1', 'max:1000000']];
        $fields = match ($kind) {
            'students' => $request->user()->role === 'Teacher' ? ['assignment_id'] : ['session_id', 'class_id', 'section_label'], 'marks' => ['exam_subject_id', 'section_label'], 'results','merit' => ['exam_class_id', 'run_id', 'section_label'],default => abort(404)
        };
        foreach ($fields as $field) {
            $rules[$field] = $field === 'section_label' ? ['nullable', 'string', 'max:40'] : [in_array($field, ['assignment_id', 'exam_subject_id', 'exam_class_id']) ? 'required' : 'nullable', 'integer', 'min:1'];
        }
        if ($kind === 'students' && $request->user()->role === 'Admin') {
            $rules += ['search' => ['nullable', 'string', 'max:150'], 'status' => ['nullable', Rule::in(['Active', 'Archived'])]];
        }
        $data = $request->validate($rules);
        abort_if(array_diff(array_keys($request->query()), array_keys($rules)), 422);
        $snapshot = DB::transaction(function () use ($request, $kind, $data) {
            SchoolProfile::whereKey(1)->lockForUpdate()->firstOrFail();
            $actor = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            abort_unless($actor->auth_version === $request->session()->get('staff_auth_version'), 403);
            if ($kind === 'students') {
                if ($actor->role === 'Teacher') {
                    $service = app(TeacherRoster::class);
                    $assignment = $service->assignment($actor, $data['assignment_id']);
                    $rows = $service->query($actor, $assignment)->orderBy('s.student_code')->offset((($data['page'] ?? 1) - 1) * 1000)->limit(1000)->get()->map(fn ($r) => [(string) $r->student_id, $r->full_name, $r->roll_number, $r->class, $r->section])->all();
                    $headers = ['Student ID', 'Name', 'Roll', 'Class', 'Section'];
                } else {
                    Gate::forUser($actor)->authorize('read-academic-records', [Student::class]);
                    $q = AcademicRecordReads::query(Student::class, $actor)->when($data['status'] ?? null, fn ($q, $v) => $q->where('status', $v))->when($data['search'] ?? null, fn ($q, $v) => $q->where(fn ($q) => $q->where('student_code', 'like', '%'.addcslashes($v, '%_\\').'%')->orWhere('full_name', 'like', '%'.addcslashes($v, '%_\\').'%')));
                    if (array_filter(array_intersect_key($data, array_flip(['session_id', 'class_id', 'section_label'])))) {
                        $q->whereHas('enrollments', function ($q) use ($data) {
                            if ($data['session_id'] ?? null) {
                                $q->where('session_id', $data['session_id']);
                            }
                            if ($data['class_id'] ?? null) {
                                $q->where('class_id', $data['class_id']);
                            }
                            if ($data['section_label'] ?? null) {
                                $q->where('section_label', $data['section_label']);
                            }
                        });
                    }
                    $rows = $q->orderBy('student_code')->offset((($data['page'] ?? 1) - 1) * 1000)->limit(1000)->get()->map(fn ($s) => [$s->student_code, $s->full_name, $s->dob->toDateString(), $s->gender, $s->admission_date->toDateString(), $s->status])->all();
                    $headers = ['Student ID', 'Name', 'DOB (AD)', 'Gender', 'Admission Date', 'Status'];
                }
            } elseif ($kind === 'marks') {
                $subject = MarksAccess::subjects($actor)->whereKey($data['exam_subject_id'])->first();
                abort_unless($subject, 403);
                $sectionLabel = SectionLabel::normalize($data['section_label'] ?? '');
                abort_unless(MarksAccess::allowed($actor, $subject, $sectionLabel), 403);
                Gate::forUser($actor)->authorize('enter', [MarksBatch::class, $subject, $sectionLabel]);
                $batch = MarksBatch::where('exam_subject_id', $subject->id)->where('section_label', $sectionLabel)->first();
                $query = MarksAccess::roster($actor, $subject, $sectionLabel);
                if ($batch?->current_submission_id && in_array($batch->status, ['Submitted', 'Verified'], true)) {
                    $query->leftJoin('submitted_marks as sm', fn ($j) => $j->on('sm.participant_subject_id', '=', 'ps.id')->where('sm.submission_id', $batch->current_submission_id));
                    $query->addSelect(['sm.theory_mark', 'sm.practical_mark', 'sm.theory_absent', 'sm.practical_absent']);
                }
                $published = $subject->examClass->currentPublication;
                if ($published) {
                    $query = DB::table('subject_results as r')->join('student_results as sr', 'sr.id', '=', 'r.student_result_id')->join('participant_subjects as ps', 'ps.id', '=', 'r.participant_subject_id')->join('exam_participants as p', 'p.id', '=', 'ps.participant_id')->join('submitted_marks as sm', 'sm.id', '=', 'r.submitted_mark_id')->where('sr.result_run_id', $published->result_run_id)->where('ps.exam_subject_id', $subject->id)->where('ps.section_label', $sectionLabel)->select(['sm.theory_mark', 'sm.practical_mark', 'sm.theory_absent', 'sm.practical_absent'])->selectRaw("JSON_UNQUOTE(JSON_EXTRACT(sr.identity_snapshot,'$.student_code')) AS student_code,JSON_UNQUOTE(JSON_EXTRACT(sr.identity_snapshot,'$.full_name')) AS full_name,JSON_UNQUOTE(JSON_EXTRACT(sr.identity_snapshot,'$.roll_number')) AS roll_snapshot");
                }
                $source = 'UNPUBLISHED '.($batch?->status ?? 'Pending').' / draft '.($batch?->draft_revision ?? 0).' / submission '.($batch?->current_submission_id ?? 'none');
                if ($published) {
                    $source = 'PUBLISHED '.$published->id.' / run '.$published->result_run_id;
                }
                $source .= ' / '.$subject->examClass->examination->code.' / '.$subject->code_snapshot.' / cohort '.$sectionLabel;
                $parts = array_values(array_filter(['theory', 'practical'], fn ($part) => $subject->{$part.'_max'} !== null));
                $headers = ['Student ID', 'Name', 'Roll'];
                foreach ($parts as $part) {
                    $headers[] = ucfirst($part);
                    $headers[] = ucfirst($part).' Absent';
                }
                $headers[] = 'Source';
                $rows = $query->orderBy('p.student_id')->offset((($data['page'] ?? 1) - 1) * 1000)->limit(1000)->get()->map(function ($r) use ($source, $parts) {
                    $values = [$r->student_code, $r->full_name, $r->roll_snapshot];
                    foreach ($parts as $part) {
                        $values[] = $r->{$part.'_mark'};
                        $values[] = $r->{$part.'_absent'} ? 'TRUE' : 'FALSE';
                    }
                    $values[] = $source;

                    return $values;
                })->all();
            } else {
                abort_unless($actor->role === 'Admin', 403);
                $class = ExamClass::findOrFail($data['exam_class_id']);
                $publication = $class->currentPublication;
                $run = ($data['run_id'] ?? null) ? $class->resultRuns()->whereKey($data['run_id'])->firstOrFail() : $publication?->resultRun;
                abort_unless($run && $run->status === 'Complete', 409, 'Select a complete immutable result run.');
                Gate::forUser($actor)->authorize('view', $run);
                $label = $publication?->result_run_id === $run->id ? 'PUBLISHED '.$publication->id : 'UNPUBLISHED';
                $label .= ' / run '.$run->run_no.' / source '.$run->source_revision;
                $query = $run->studentResults();
                if ($data['section_label'] ?? null) {
                    abort_unless($class->participants()->where('section_label', $data['section_label'])->exists(), 404);
                    $query->whereHas('participant', fn ($p) => $p->where('section_label', $data['section_label']));
                }
                if ($kind === 'merit') {
                    $query->where('result_status', 'Pass')->orderBy('comparability_signature')->orderBy('rank_number');
                }
                $rows = $query->orderBy('participant_id')->offset((($data['page'] ?? 1) - 1) * 1000)->limit(1000)->get()->map(fn ($r) => [$r->identity_snapshot['student_code'], $r->identity_snapshot['full_name'], $r->identity_snapshot['symbol'], $r->identity_snapshot['class'], $r->identity_snapshot['section'] ?? 'Sectionless', $r->obtained_total, $r->percentage_display, $r->gpa_display, $r->result_status, $r->rank_number, bin2hex($r->comparability_signature), $label])->all();
                $headers = ['Student ID', 'Name', 'Symbol', 'Class', 'Section', 'Total', 'Percentage', 'GPA', 'Result', 'Rank', 'Comparable Cohort', 'Source'];
            }
            app(ExaminationMutation::class)->audit($actor, 'export.'.$kind, 'User', $actor->id, ['rows' => count($rows), 'scope' => array_diff_key($data, ['search' => true])]);

            $metadata = ['Version' => 'NATIJA-EXPORT-v1', 'Kind' => $kind, 'Source' => $label ?? ($source ?? 'CURRENT ACADEMIC RECORDS'), 'Scope' => array_diff_key($data, ['search' => true]), 'Page' => (string) ($data['page'] ?? 1), 'Page Size' => '1000', 'Rows' => (string) count($rows)];

            return compact('headers', 'rows', 'metadata');
        });

        return response($xlsx->table($snapshot['headers'], $snapshot['rows'], 'Export', $snapshot['metadata']))->header('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')->header('Content-Disposition', 'attachment; filename="'.$kind.'-page-'.($data['page'] ?? 1).'.xlsx"')->header('Cache-Control', 'no-store, private');
    }
}
