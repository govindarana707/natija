<?php

namespace App\Services\Dashboard;

use App\Authorization\AcademicRecordReads;
use App\Models\AcademicSession;
use App\Models\AuditEvent;
use App\Models\ExamClass;
use App\Models\Examination;
use App\Models\SchoolProfile;
use App\Models\Student;
use App\Models\SchoolClass;
use App\Models\Teacher;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class AdminDashboard
{
    private const ACTIVITIES = [
        'academic.session_created' => 'Academic session created', 'academic.session_activate' => 'Academic session activated', 'academic.session_closed' => 'Academic session closed',
        'academic.offering_created' => 'Class offering created', 'academic.subject_offering_created' => 'Subject offering created',
        'student.registered' => 'Student registered', 'student.enrolled' => 'Student enrolled', 'student.enrollment_activated' => 'Enrollment activated',
        'teacher.registered' => 'Teacher registered', 'teacher.assignment_planned' => 'Teaching assignment planned', 'teacher.assignment_activate' => 'Teaching assignment activated',
        'exam.created' => 'Examination created', 'exam.subject_added' => 'Examination subject configured', 'exam.roster_prepare' => 'Examination roster prepared', 'exam.roster_finalize' => 'Examination roster finalized', 'exam.schedule_saved' => 'Examination schedule saved', 'exam.transitioned' => 'Examination lifecycle updated',
        'marks.draft_saved' => 'Marks draft saved', 'marks.submitted' => 'Marks submitted', 'marks.verified' => 'Marks verified', 'marks.returned' => 'Marks returned for correction', 'exam.symbol_allocated' => 'Examination symbol allocated',
        'results.republished' => 'Corrected results republished',
        'results.processed' => 'Class results processed', 'results.verified' => 'Class results verified', 'results.published' => 'Class results published', 'results.withdrawn' => 'Class publication withdrawn',
    ];

    public function read(User $actor): array
    {
        Gate::forUser($actor)->authorize('access-admin-portal');
        Gate::forUser($actor)->authorize('viewAny', Examination::class);
        $session = AcademicSession::where('status', 'Active')->first(['id', 'label']);
        $sessionId = $session?->id;
        $now = now();
        $today = $now->copy()->timezone('Asia/Kathmandu')->toDateString();
        $query = Examination::where('session_id', $sessionId)
            ->orderByRaw("CASE WHEN status IN ('Marks Entry','Processing','In Progress') THEN 0
                WHEN status IN ('Draft','Scheduled') AND starts_on >= ? THEN 1
                WHEN status IN ('Draft','Scheduled') THEN 2 ELSE 3 END", [$today])
            ->orderByRaw("CASE WHEN status IN ('Draft','Scheduled') THEN starts_on END")
            ->orderByDesc('starts_on')->orderByDesc('id');
        $page = (clone $query)->paginate(8);
        $stats = [
            ['label' => 'Students', 'value' => $session ? AcademicRecordReads::query(Student::class, $actor)
                ->where('status', 'Active')->whereHas('enrollments', fn ($q) => $q->where('session_id', $sessionId)->where('status', 'Active'))->count() : 0],
            ['label' => 'Teachers', 'value' => $session ? AcademicRecordReads::query(Teacher::class, $actor)
                ->where('status', 'Active')->where('employment_status', 'Active')
                ->whereHas('teacherAssignments', fn ($q) => $q->where('status', 'Active')->where('starts_at', '<=', $now)
                    ->where(fn ($end) => $end->whereNull('ends_at')->orWhere('ends_at', '>', $now))
                    ->whereHas('schoolClass', fn ($class) => $class->where('session_id', $sessionId)))->count() : 0],
            ['label' => 'Classes', 'value' => $session ? AcademicRecordReads::query(SchoolClass::class, $actor)
                ->where('session_id', $sessionId)->where('status', 'Active')->count() : 0],
            ['label' => 'Examinations', 'value' => $page->total()],
        ];

        // Load complete examinations. The first page feeds pending work even on older pages.
        $priority = $page->onFirstPage() ? $page->getCollection() : $query->limit($page->perPage())->get();
        $exams = $priority->merge($page->getCollection());
        $exams->load(['examClasses' => fn ($q) => $q->with('schoolClass:id,session_id,name,section_mode,status')
            ->withCount(['examSubjects', 'examSubjects as scheduled_subjects_count' => fn ($q) => $q->whereNotNull('starts_at'),
                'participants as unsymbolized_count' => fn ($q) => $q->where('roster_status', 'Included')->whereNull('symbol')])
            ->orderBy('id')]);
        $classes = $exams->flatMap->examClasses;
        $examsById = $exams->keyBy('id');
        $blockedIds = $classes->where('exam_subjects_count', 0)->pluck('exam_id')->flip();
        $ids = $classes->pluck('id');
        // One subject and section counts as ready only when all Included rows are ready.
        $required = DB::table('marks as m')->join('exam_participants as p', 'p.id', '=', 'm.participant_id')
            ->whereIn('m.exam_class_id', $ids)->where('p.roster_status', 'Included')
            ->selectRaw("m.exam_class_id,m.exam_subject_id,m.section_label,COUNT(*) AS students,
             SUM(m.status IN ('Submitted','Verified')) AS submitted,
             SUM(m.status='Verified' AND m.reviewed_by IS NOT NULL AND m.reviewed_at IS NOT NULL) AS verified,
             SUM(m.status='Draft') AS draft, SUM(m.status='Returned') AS returned")
            ->groupBy('m.exam_class_id', 'm.exam_subject_id', 'm.section_label')->get()->groupBy('exam_class_id');
        $scheduled = DB::table('exam_subjects')->whereNotNull('starts_at')->whereIn('id', $required->flatten(1)->pluck('exam_subject_id')->unique())->pluck('id');
        $rows = [];
        $pending = [];
        foreach ($classes as $c) {
            $exam = $examsById->get($c->exam_id);
            $label = $exam->name.' — '.$c->schoolClass->name;
            $blocked = $exam->configuration_locked_at && $blockedIds->has($exam->id);
            $scopes = $required->get($c->id, collect());
            $total = $scopes->count();
            $submitted = 0;
            $verified = 0;
            $returned = 0;
            $draft = 0;
            foreach ($scopes as $scope) {
                $submitted += (int) ($scope->submitted == $scope->students);
                $verified += (int) ($scope->verified == $scope->students);
                $returned += (int) ($scope->returned > 0);
                $draft += (int) ($scope->draft > 0);
            }
            $published = $c->isPublished() && $c->verified_source_revision === $c->source_revision;
            $incomplete = ! $c->exam_subjects_count;
            $progress = $incomplete ? 'Subjects not configured' : (! $c->roster_confirmed_at ? 'Roster not finalized' : ($total === 0 ? 'No eligible marks' : null));
            $status = $blocked ? 'Recovery approval required' : ($c->published_at ? $c->result_state : $exam->status);
            $rows[] = ['examId' => $exam->id, 'name' => $exam->name, 'class' => $c->schoolClass->name, 'type' => $exam->type_code, 'status' => $status, 'lifecycle' => $exam->status, 'marksStatus' => $progress ?? ($verified === $total ? 'Verified' : ($returned ? 'Returned' : ($submitted > $verified ? 'Awaiting verification' : ($draft ? 'Draft' : 'Pending')))), 'publicationStatus' => $c->published_at ? $c->result_state : 'Not published', 'progress' => $progress, 'total' => $total, 'submitted' => $submitted, 'verified' => $verified, 'percent' => $total ? (int) floor(100 * $verified / $total) : null, 'url' => route('admin.examinations.show', $exam)];
            if ($blocked || ! $priority->contains($exam)) {
                continue;
            }
            $workflow = route('admin.examinations.workflow', ['exam' => $exam->id, 'class' => $c->id]);
            $add = function ($text, $url) use (&$pending, $label, $exam, $c) {
                $pending[] = ['label' => $label.': '.$text, 'exam' => $exam->name, 'id' => $exam->id, 'task' => $c->schoolClass->name.' · '.$text, 'url' => $url];
            };
            if ($exam->status === 'Draft') {
                if ($incomplete && ! $exam->configuration_locked_at) {
                    $add('Configure subjects', route('admin.examinations.show', $exam));
                } elseif (! $incomplete && $c->exam_subjects_count && ! $c->roster_confirmed_at) {
                    $add('Review roster preparation/finalization', $workflow);
                } elseif ($c->roster_confirmed_at) {
                    if ($c->unsymbolized_count) {
                        $add('Allocate missing symbols', $workflow);
                    }
                    if ($scopes->pluck('exam_subject_id')->unique()->diff($scheduled)->isNotEmpty()) {
                        $add('Complete examination schedules', $workflow);
                    }
                }
            }
            if ($exam->status === 'Marks Entry' && $c->roster_confirmed_at && $total && ! $c->hasOutput() && ! $c->published_at) {
                $url = route('admin.marks-entry', ['exam_id' => $exam->id, 'class_id' => $c->class_id]);
                if ($submitted < $total) {
                    $add($returned ? 'Correct returned / incomplete marks' : 'Complete pending marks', $url);
                }
                if ($submitted > $verified) {
                    $add('Review submitted marks awaiting verification', $url);
                }
            }
            if ($exam->status === 'Processing' && $total && $verified === $total && ! $c->published_at) {
                $url = route('admin.results', ['exam_id' => $exam->id, 'exam_class_id' => $c->id]);
                if (! $c->hasOutput()) {
                    $add('Review verified marks for result processing', $url);
                } elseif (in_array($c->result_state, ['Processed', 'Verified'], true)) {
                    if (! $c->verified_at) {
                        $add('Review results awaiting verification', $url);
                    } elseif ($c->verified_source_revision === $c->source_revision) {
                        $add('Review verified results for publication', $url);
                    }
                }
            }
        }
        $unconfigured = $exams->filter(fn ($exam) => $exam->examClasses->isEmpty());
        foreach ($unconfigured as $exam) {
            $rows[] = ['examId' => $exam->id, 'name' => $exam->name, 'class' => 'Not configured', 'type' => $exam->type_code, 'status' => $exam->status, 'lifecycle' => $exam->status, 'marksStatus' => 'Not configured', 'publicationStatus' => 'Not published', 'progress' => 'Classes not configured', 'total' => 0, 'submitted' => 0, 'verified' => 0, 'percent' => null, 'url' => route('admin.examinations.show', $exam)];
            if ($priority->contains($exam) && $exam->status === 'Draft' && ! $exam->configuration_locked_at) {
                $pending[] = ['label' => $exam->name.': Configure examination classes', 'exam' => $exam->name, 'id' => $exam->id, 'task' => 'Configure examination classes', 'url' => route('admin.examinations.show', $exam)];
            }
        }
        $byExam = collect($rows)->groupBy('examId');
        $groups = $page->getCollection()->map(function ($exam) use ($byExam, $today) {
            $children = $byExam->get($exam->id, collect());

            return [
                'exam' => $exam, 'classes' => $children,
                'upcoming' => in_array($exam->status, ['Draft', 'Scheduled'], true) && $exam->starts_on->toDateString() >= $today,
                'blocked' => $children->contains('status', 'Recovery approval required'),
                'verified' => $children->sum('verified'), 'total' => $children->sum('total'),
                'published' => $children->where('publicationStatus', 'Published')->count(),
            ];
        });
        $pending = collect($pending)->sortBy(fn ($task) => match (true) {
            str_starts_with($task['url'], route('admin.results')) => 0,
            str_starts_with($task['url'], route('admin.marks-entry')) => 1,
            default => 2,
        })->take(10)->values();
        $message = ! $session ? 'No Active academic session is configured.' : ($page->total() ? null : 'No examinations are configured for the Active session.');

        return [
            'showMarksAction' => $pending->contains(fn ($t) => str_starts_with($t['url'], route('admin.marks-entry'))),
            'showResultsAction' => $pending->contains(fn ($t) => str_starts_with($t['url'], route('admin.results'))),
            'hidePreviewNotice' => true, 'preview' => ['school' => SchoolProfile::whereKey(1)->value('name') ?? 'School profile not configured', 'year' => $session?->label ?? 'Not configured'],
            'statistics' => $stats, 'examGroups' => $groups, 'examinations' => $groups->pluck('classes')->collapse()->all(),
            'pendingWork' => $pending->all(), 'activities' => $session ? $this->activities($session->id) : [],
            'latestResult' => $session ? $this->latestResult($session->id) : null,
            'statusMessage' => $message, 'pagination' => $page,
        ];
    }
    private function latestResult(int $sessionId): ?object
    {
        $latest = ExamClass::where('session_id', $sessionId)->where('result_state', 'Published')
            ->whereColumn('verified_source_revision', 'source_revision')->whereNotNull('published_at')
            ->orderByDesc('published_at')->orderByDesc('id')->limit(1)->select('exam_id');
        $summary = DB::table('exam_classes as c')->join('student_results as r', 'r.exam_class_id', '=', 'c.id')
            ->join('examinations as e', 'e.id', '=', 'c.exam_id')
            ->where('c.exam_id', '=', $latest)->where('c.session_id', $sessionId)->where('c.result_state', 'Published')
            ->whereColumn('c.verified_source_revision', 'c.source_revision')->whereNotNull('c.published_at')
            ->groupBy('e.id', 'e.name')
            ->selectRaw("e.id, e.name, MAX(c.published_at) AS published_at, COUNT(DISTINCT c.id) AS classes,
                COUNT(*) AS total, SUM(r.result_status='Pass') AS passed, SUM(r.result_status='NG') AS ng")
            ->first();
        if ($summary) {
            $summary->percent = number_format(100 * $summary->passed / $summary->total, 1);
            $summary->published = CarbonImmutable::parse($summary->published_at)->setTimezone('Asia/Kathmandu')->format('j M Y, g:i A');
        }

        return $summary;
    }

    private function activities(int $sessionId): array
    {
        // Resolve the allowlisted event's entity in SQL. Audit payloads and reasons stay private.
        $classes = DB::table('classes')->where('session_id', $sessionId)->select('id');
        $enrollments = DB::table('enrollments')->where('session_id', $sessionId);
        $assignments = DB::table('teacher_assignments')->whereIn('class_id', $classes);
        $examClasses = DB::table('exam_classes')->where('session_id', $sessionId)->select('id');
        $entities = [
            'AcademicSession' => [$sessionId], 'SchoolClass' => $classes,
            'Student' => (clone $enrollments)->select('student_id'), 'Enrollment' => $enrollments->select('id'),
            'Teacher' => (clone $assignments)->select('teacher_user_id'), 'TeacherAssignment' => $assignments->select('id'),
            'Examination' => DB::table('examinations')->where('session_id', $sessionId)->select('id'),
            'ExamClass' => $examClasses, 'ExamSubject' => DB::table('exam_subjects')->whereIn('exam_class_id', $examClasses)->select('id'),
            'ExamParticipant' => DB::table('exam_participants')->whereIn('exam_class_id', $examClasses)->select('id'),
            'Mark' => DB::table('marks')->whereIn('exam_class_id', $examClasses)->select('id'),
        ];

        return AuditEvent::whereIn('action', array_keys(self::ACTIVITIES))
            ->where(function ($events) use ($entities) {
                foreach ($entities as $type => $ids) {
                    $events->orWhere(fn ($q) => $q->where('entity_type', $type)->whereIn('entity_id', $ids));
                }
            })
            ->with('actor:id,name')->orderByDesc('occurred_at')->orderByDesc('id')->limit(5)
            ->get(['id', 'actor_id', 'action', 'occurred_at'])->map(function ($event) {
                $local = $event->occurred_at->setTimezone('Asia/Kathmandu');

                return ['description' => self::ACTIVITIES[$event->action], 'actor' => $event->actor?->name ?? 'System',
                    'iso' => $local->toIso8601String(), 'time' => $local->format('j M, g:i A'), 'fullTime' => $local->format('Y-m-d H:i').' NPT'];
            })->all();
    }
}
