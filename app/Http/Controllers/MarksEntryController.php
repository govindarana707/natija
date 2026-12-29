<?php

namespace App\Http\Controllers;

use App\Authorization\MarksAccess;
use App\Http\Requests\SaveMarksRequest;
use App\Models\AcademicSession;
use App\Models\Examination;
use App\Models\MarksBatch;
use App\Models\SchoolClass;
use App\Models\SchoolProfile;
use App\Services\Marks\MarksEntryService;
use App\Services\Marks\MarksReviewService;
use App\Services\Marks\MarksSubmissionService;
use App\Support\SectionLabel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class MarksEntryController extends Controller
{
    private function guard(Request $request): void
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        Gate::authorize($request->user()->role === 'Admin' ? 'access-admin-portal' : 'access-teacher-portal');
    }

    public function index(Request $request)
    {
        $this->guard($request);
        if ($request->exists('section_label')) {
            $request->merge(['section_label' => SectionLabel::normalize($request->input('section_label'))]);
        }
        $filters = $request->validate(['exam_id' => ['nullable', 'integer', 'min:1'], 'class_id' => ['nullable', 'integer', 'min:1'], 'section_label' => ['nullable', 'string', 'max:40'], 'exam_subject_id' => ['nullable', 'integer', 'min:1'], 'page' => ['sometimes', 'integer', 'min:1', 'max:1000000']]);
        $actor = $request->user();
        $teacher = $actor->role === 'Teacher';
        $base = MarksAccess::subjects($actor);
        $examOptions = Examination::whereIn('id', (clone $base)->join('exam_classes as ec', 'ec.id', '=', 'exam_subjects.exam_class_id')->select('ec.exam_id'))->orderByDesc('starts_on')->limit(100)->get(['id', 'name', 'code']);
        $options = (clone $base)->when($filters['exam_id'] ?? null, fn ($q, $id) => $q->whereHas('examClass', fn ($q) => $q->where('exam_id', $id)));
        $offeringOptions = SchoolClass::whereIn('id', (clone $options)->select('exam_subjects.class_id'))->with('session:id,label')->orderByDesc('session_id')->orderBy('display_order')->limit(500)->get();
        if ($filters['class_id'] ?? null) {
            $options->where('exam_subjects.class_id', $filters['class_id']);
        }
        $subjectOptions = (clone $options)->with('examClass.examination:id,code,name')->orderBy('code_snapshot')->limit(500)->get();
        $subject = null;
        $batch = null;
        $rows = null;
        $scope = null;
        $total = 0;
        $complete = 0;
        $editable = false;
        $reviewable = false;
        $sectionOptions = collect();
        if ($filters['exam_subject_id'] ?? null) {
            $subject = MarksAccess::subjects($actor)->find($filters['exam_subject_id']);
            abort_unless($subject, 403);
            $sectionOptions = MarksAccess::sections($actor, $subject)->orderBy('access_ps.section_label')->pluck('access_ps.section_label');
        }
        $sectionLabel = SectionLabel::normalize($filters['section_label'] ?? '');
        if ($subject && ($sectionLabel !== '' || $subject->schoolClass->section_mode === 'Sectionless')) {
            abort_unless($sectionOptions->contains($sectionLabel), 403);
            Gate::authorize('enter', [MarksBatch::class, $subject, $sectionLabel]);
            $class = $subject->examClass;
            $exam = $class->examination;
            abort_unless((! ($filters['exam_id'] ?? null) || $exam->id === (int) $filters['exam_id']) && (! ($filters['class_id'] ?? null) || $class->class_id === (int) $filters['class_id']), 403);
            $batch = MarksBatch::where('exam_subject_id', $subject->id)->where('section_label', $sectionLabel)->first();
            $query = MarksAccess::roster($actor, $subject, $sectionLabel);
            $total = (clone $query)->count();
            $valueSource = 'me';
            if ($batch?->current_submission_id && in_array($batch->status, ['Submitted', 'Verified'], true)) {
                $query->leftJoin('submitted_marks as sm', fn ($j) => $j->on('sm.participant_subject_id', '=', 'ps.id')->where('sm.submission_id', $batch->current_submission_id))
                    ->select(['ps.id as participant_subject_id', 'p.roll_snapshot', 'me.id as entry_id', 'me.revision as entry_revision', 'sm.theory_mark', 'sm.practical_mark', 'sm.theory_absent', 'sm.practical_absent'])
                    ->selectRaw("JSON_UNQUOTE(JSON_EXTRACT(p.identity_snapshot,'$.student_code')) AS student_code, JSON_UNQUOTE(JSON_EXTRACT(p.identity_snapshot,'$.full_name')) AS full_name");
                $valueSource = 'sm';
            }
            $progress = clone $query;
            foreach (['theory', 'practical'] as $component) {
                if ($subject->{$component.'_max'} !== null) {
                    $progress->where(fn ($q) => $q->whereNotNull($valueSource.'.'.$component.'_mark')->orWhere($valueSource.'.'.$component.'_absent', 1));
                }
            }
            $complete = $progress->count();
            $rows = $query->orderByRaw('p.roll_snapshot IS NULL')->orderByRaw('CAST(p.roll_snapshot AS UNSIGNED)')->orderBy('p.student_id')->paginate(25)->appends($filters);
            abort_if($rows->currentPage() > $rows->lastPage(), 404);
            $scope = ['exam_id' => $exam->id, 'class_id' => $class->class_id, 'section_label' => $sectionLabel, 'exam_subject_id' => $subject->id, 'expected_exam_revision' => $exam->revision, 'configuration_revision' => $class->configuration_revision, 'roster_revision' => $class->roster_revision, 'batch_revision' => $batch?->draft_revision ?? 0];
            $reviewable = ! $teacher && $batch?->status === 'Submitted' && $exam->status === 'Marks Entry' && ! $class->resultRuns()->exists() && ! $class->publications()->exists();
            $editable = $exam->status === 'Marks Entry' && $exam->configuration_locked_at !== null && $class->roster_confirmed_at !== null && (! $batch || in_array($batch->status, ['Pending', 'Draft', 'Returned'], true)) && ! $class->resultRuns()->exists() && ! $class->publications()->exists();
        }

        return view($teacher ? 'teacher.marks-entry' : 'admin.marks-entry', compact('filters', 'teacher', 'examOptions', 'offeringOptions', 'subjectOptions', 'sectionOptions', 'sectionLabel', 'subject', 'batch', 'rows', 'scope', 'total', 'complete', 'editable', 'reviewable') + ['preview' => ['school' => SchoolProfile::find(1)?->name ?? 'NATIJA', 'year' => AcademicSession::where('status', 'Active')->value('label') ?? 'Not set']]);
    }

    public function save(SaveMarksRequest $request, MarksEntryService $service, MarksSubmissionService $submissions, MarksReviewService $reviews)
    {
        $this->guard($request);
        $data = $request->validated();
        if (in_array($data['action'], ['verify', 'return'], true)) {
            Gate::authorize('review', MarksBatch::class);
            $reviews->review($request->user()->id, $request->session()->get('staff_auth_version'), $data);
        } elseif ($data['action'] === 'submit') {
            $submissions->submit($request->user()->id, $request->session()->get('staff_auth_version'), $data);
        } else {
            $service->save($request->user()->id, $request->session()->get('staff_auth_version'), $data);
        }

        return redirect()->route($request->user()->role === 'Admin' ? 'admin.marks-entry' : 'teacher.marks-entry', array_intersect_key($data, array_flip(['exam_id', 'class_id', 'section_label', 'exam_subject_id'])))->with('marksSaved', match ($data['action']) {
            'submit' => 'Marks submitted and locked. Immutable submission history is preserved.', 'verify' => 'Submission verified against its immutable snapshot.', 'return' => 'Submission returned for authorized correction and resubmission.', default => 'Draft request completed. Saved values remain separate from missing marks and explicit absence.'
        });
    }
}
