<?php

namespace App\Http\Controllers;

use App\Authorization\MarksAccess;
use App\Http\Requests\SaveMarksRequest;
use App\Models\AcademicSession;
use App\Models\Examination;
use App\Models\Mark;
use App\Models\SchoolClass;
use App\Models\SchoolProfile;
use App\Services\Marks\MarksEntryService;
use App\Support\SectionLabel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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
        $filters = $request->validate(['exam_id' => ['nullable', 'integer', 'min:1'], 'class_id' => ['nullable', 'integer', 'min:1'], 'section_label' => ['nullable', 'string', 'max:40'], 'exam_subject_id' => ['nullable', 'integer', 'min:1'], 'subject_id' => ['nullable', 'integer', 'min:1'], 'page' => ['sometimes', 'integer', 'min:1', 'max:1000000'], 'overview_page' => ['sometimes', 'integer', 'min:1', 'max:1000000']]);
        $actor = $request->user();
        $teacher = $actor->role === 'Teacher';
        $base = MarksAccess::subjects($actor);
        $examOptions = Examination::whereIn('id', (clone $base)->join('exam_classes as ec', 'ec.id', '=', 'exam_subjects.exam_class_id')->select('ec.exam_id'))->orderByDesc($teacher ? 'starts_on' : 'id')->limit(100)->get(['id', 'name', 'code']);
        $subject = null;
        if ($filters['exam_subject_id'] ?? null) {
            $subject = (clone $base)->with(['examClass.examination', 'schoolClass'])->find($filters['exam_subject_id']);
            abort_unless($subject, 403);
        }
        if (! $teacher) {
            // A newer examination can have earlier dates than one already scheduled.
            $filters['exam_id'] ??= $subject?->examClass->exam_id ?? $examOptions->first()?->id;
        }
        $options = (clone $base)->when($filters['exam_id'] ?? null, fn ($q, $id) => $q->whereHas('examClass', fn ($q) => $q->where('exam_id', $id)));
        $offeringOptions = SchoolClass::whereIn('id', (clone $options)->select('exam_subjects.class_id'))->with('session:id,label')->orderByDesc('session_id')->orderBy('display_order')->limit(500)->get();
        if ($filters['class_id'] ?? null) {
            $options->where('exam_subjects.class_id', $filters['class_id']);
        }
        $subjectOptions = (clone $options)
            ->when($teacher, fn ($query) => $query->with(['examClass.examination:id,code,name', 'schoolClass:id,name,section_mode']))
            ->orderBy('code_snapshot')->limit(500)->get();
        $states = collect();
        $rows = null;
        $scope = null;
        $total = 0;
        $complete = 0;
        $editable = false;
        $reviewable = false;
        $sectionOptions = collect();
        if ($subject) {
            $sectionOptions = MarksAccess::sections($actor, $subject)->orderBy('access_ps.section_label')->pluck('access_ps.section_label');
        }
        $sectionLabel = SectionLabel::normalize($filters['section_label'] ?? '');
        if ($subject && ($sectionLabel !== '' || $subject->schoolClass->section_mode === 'Sectionless')) {
            abort_unless($sectionOptions->contains($sectionLabel), 403);
            Gate::authorize('enter', [Mark::class, $subject, $sectionLabel]);
            $class = $subject->examClass;
            $exam = $class->examination;
            abort_unless((! ($filters['exam_id'] ?? null) || $exam->id === (int) $filters['exam_id']) && (! ($filters['class_id'] ?? null) || $class->class_id === (int) $filters['class_id']), 403);
            $query = MarksAccess::roster($actor, $subject, $sectionLabel);
            $total = (clone $query)->count();
            $valueSource = 'ps';
            $states = (clone $query)->select('ps.status')->selectRaw('COUNT(*) as amount')->groupBy('ps.status')->pluck('amount', 'status');
            $progress = clone $query;
            foreach (['theory', 'practical'] as $component) {
                if ($subject->{$component.'_max'} !== null) {
                    $progress->where(fn ($q) => $q->whereNotNull($valueSource.'.'.$component.'_mark')->orWhere($valueSource.'.'.$component.'_absent', 1));
                }
            }
            $complete = $progress->count();
            $rows = $query->orderByRaw('p.roll_snapshot IS NULL')->orderByRaw('CAST(p.roll_snapshot AS UNSIGNED)')->orderBy('p.student_id')->paginate(25)->appends($filters);
            abort_if($rows->currentPage() > $rows->lastPage(), 404);
            $scope = ['exam_id' => $exam->id, 'class_id' => $class->class_id, 'section_label' => $sectionLabel, 'exam_subject_id' => $subject->id, 'expected_exam_revision' => $exam->revision, 'configuration_revision' => $class->configuration_revision, 'roster_revision' => $class->roster_revision, 'source_revision' => $class->source_revision];
            $open = in_array($exam->status, ['Marks Entry', 'Processing'], true) && $exam->configuration_locked_at && $class->roster_confirmed_at && ! $class->published_at;
            $reviewable = ! $teacher && $open;
            $editable = $open && (clone $query)->whereIn('ps.status', ['Pending', 'Draft', 'Returned'])->when($exam->status === 'Processing', fn ($q) => $q->whereNotNull('ps.correction_authorized_by'))->exists();
        }

        $roster = compact('teacher', 'sectionLabel', 'subject', 'states', 'rows', 'scope', 'total', 'complete', 'editable', 'reviewable');
        if (! $teacher && $scope && $request->ajax()) {
            return view('admin.partials.marks-roster', $roster);
        }

        $overview = null;
        $showSections = false;
        if (! $teacher) {
            // A subject filter spans classes. A roster link identifies a specific exam subject.
            $list = array_intersect_key($filters, array_flip(['exam_id', 'class_id', 'subject_id', 'section_label']));
            if ($subject) {
                $list['class_id'] = $subject->class_id;
                $list['subject_id'] = $subject->subject_id;
                $filters = array_replace($filters, $list);
            }
            $showSections = $offeringOptions->when($list['class_id'] ?? null, fn ($classes, $id) => $classes->where('id', $id))
                ->contains('section_mode', 'Sectioned');
            if ($showSections) {
                $sectionOptions = DB::table('marks')->whereIn('exam_subject_id', (clone $options)->select('exam_subjects.id'))
                    ->where('section_label', '!=', '')->distinct()->orderBy('section_label')->pluck('section_label');
            } else {
                unset($list['section_label'], $filters['section_label']);
            }
            $overview = MarksAccess::overview($actor, $list)->paginate(10, ['*'], 'overview_page')->appends($list);
            abort_if($overview->currentPage() > $overview->lastPage(), 404);
        }

        return view($teacher ? 'teacher.marks-entry' : 'admin.marks-entry', $roster + compact('filters', 'examOptions', 'offeringOptions', 'subjectOptions', 'sectionOptions', 'overview', 'showSections') + ['preview' => ['school' => SchoolProfile::find(1)?->name ?? 'NATIJA', 'year' => AcademicSession::where('status', 'Active')->value('label') ?? 'Not set']]);
    }

    public function save(SaveMarksRequest $request, MarksEntryService $service)
    {
        $this->guard($request);
        $data = $request->validated();
        $service->save($request->user()->id, $request->session()->get('staff_auth_version'), $data);
        $message = match ($data['action']) {
            'submit' => 'Selected marks submitted and locked.',
            'verify' => 'Selected marks verified.',
            'return' => 'Selected marks returned for editing and fresh submission.',
            'correct' => 'Correction authorized. Class results require fresh processing and verification.',
            default => 'Draft saved. Blank, zero and absence are distinct.',
        };

        return redirect()->route($request->user()->role === 'Admin' ? 'admin.marks-entry' : 'teacher.marks-entry', array_intersect_key($data, array_flip(['exam_id', 'class_id', 'section_label', 'exam_subject_id'])))->with('marksSaved', $message);
    }
}
