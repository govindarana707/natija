<?php

namespace App\Services\Dashboard;

use App\Authorization\AcademicRecordReads;
use App\Models\AcademicSession;
use App\Models\AuditEvent;
use App\Models\ExamClass;
use App\Models\Examination;
use App\Models\MarksBatch;
use App\Models\SchoolProfile;
use App\Models\Student;
use App\Models\Subject;
use App\Models\Teacher;
use App\Models\User;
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
        'marks.draft_saved' => 'Marks draft saved', 'marks.submitted' => 'Marks submitted', 'marks.verified' => 'Marks verified', 'marks.returned' => 'Marks returned for correction', 'exam.symbol_allocated' => 'Examination symbol allocated', 'exam.symbol_corrected' => 'Examination symbol corrected',
        'results.processed' => 'Class results processed', 'results.verified' => 'Class results verified', 'results.published' => 'Class results published', 'results.withdrawn' => 'Class publication withdrawn',
    ];

    public function read(User $actor): array
    {
        Gate::forUser($actor)->authorize('access-admin-portal');
        Gate::forUser($actor)->authorize('viewAny', Examination::class);
        $session = AcademicSession::where('status', 'Active')->first(['id', 'label']);
        $stats = [['label' => 'Students', 'value' => AcademicRecordReads::query(Student::class, $actor)->count()], ['label' => 'Teachers', 'value' => AcademicRecordReads::query(Teacher::class, $actor)->count()], ['label' => 'Subjects', 'value' => AcademicRecordReads::query(Subject::class, $actor)->count()], ['label' => 'Examinations', 'value' => $session ? Examination::where('session_id', $session->id)->count() : 0]];
        $classes = ExamClass::whereHas('examination', fn ($q) => $q->where('session_id', $session?->id ?? 0))->with([
            'classOffering.schoolClass:id,name', 'examination.examType:id,name',
            'examination' => fn ($q) => $q->withCount(['examClasses as incomplete_configuration_count' => fn ($c) => $c->whereDoesntHave('examSubjects')]),
            'currentPublication:id,exam_class_id,result_run_id',
            'currentPublication.resultRun:id,exam_class_id,status,rank_ready,verified_at,verified_by,verified_source_revision,source_revision',
        ])->withCount(['examSubjects', 'examSubjects as scheduled_subjects_count' => fn ($q) => $q->whereHas('schedule'), 'participants as included_count' => fn ($q) => $q->where('roster_status', 'Included'), 'participants as unsymbolized_count' => fn ($q) => $q->where('roster_status', 'Included')->whereDoesntHave('currentSymbol'), 'resultRuns', 'publications'])->orderByDesc('exam_id')->orderBy('id')->paginate(15);
        $ids = $classes->pluck('id');
        // Required subject/cohort scopes come from frozen Included applicability, not created batch rows.
        $required = DB::table('participant_subjects as ps')->join('exam_participants as p', 'p.id', '=', 'ps.participant_id')->whereIn('ps.exam_class_id', $ids)->where('ps.is_applicable', 1)->where('p.roster_status', 'Included')->selectRaw('ps.exam_class_id, ps.exam_subject_id, ps.cohort_id, COUNT(*) AS students')->groupBy('ps.exam_class_id', 'ps.exam_subject_id', 'ps.cohort_id')->get()->groupBy('exam_class_id');
        $batches = MarksBatch::whereIn('exam_class_id', $ids)->with(['currentSubmission' => fn ($q) => $q->withCount('marks')])->withCount('entries')->get()->keyBy(fn ($b) => $b->exam_subject_id.':'.$b->cohort_id);
        $runs = DB::table('result_runs')->whereIn('exam_class_id', $ids)->whereRaw('run_no=(SELECT MAX(latest.run_no) FROM result_runs latest WHERE latest.exam_class_id=result_runs.exam_class_id)')->orderByDesc('run_no')->get(['id', 'exam_class_id', 'status', 'verified_at', 'verified_source_revision', 'source_revision', 'configuration_revision', 'roster_revision', 'rank_ready', 'grading_policy_id'])->groupBy('exam_class_id');
        $scheduled = DB::table('exam_schedules')->whereIn('exam_subject_id', $required->flatten(1)->pluck('exam_subject_id')->unique())->pluck('exam_subject_id');
        $rows = [];
        $pending = [];
        foreach ($classes as $c) {
            $exam = $c->examination;
            $label = $exam->name.' — '.$c->classOffering->schoolClass->name;
            $blocked = $exam->configuration_locked_at && $exam->incomplete_configuration_count > 0;
            $scopes = $required->get($c->id, collect());
            $total = $scopes->count();
            $submitted = 0;
            $verified = 0;
            $returned = 0;
            $draft = 0;
            foreach ($scopes as $scope) {
                $b = $batches->get($scope->exam_subject_id.':'.$scope->cohort_id);
                $h = $b?->currentSubmission;
                $complete = $b && $h && $h->batch_id === $b->id && $h->draft_revision === $b->draft_revision && $h->submission_no === $b->last_submission_no && $h->marks_count === (int) $scope->students && $b->entries_count === (int) $scope->students;
                if ($complete && in_array($b->status, ['Submitted', 'Verified'], true) && $h->status === $b->status) {
                    // Verified batches are also submitted; the separate counter identifies outstanding review.
                    $submitted++;
                    if ($b->status === 'Verified' && $h->reviewed_by && $h->reviewed_at) {
                        $verified++;
                    }
                }
                if ($b?->status === 'Draft') {
                    $draft++;
                }
                if ($b?->status === 'Returned') {
                    $returned++;
                }
            }
            $pub = $c->currentPublication;
            $pubRun = $pub?->resultRun;
            $published = $pub && $pub->exam_class_id === $c->id && $pubRun && $pubRun->exam_class_id === $c->id && $pubRun->status === 'Complete' && $pubRun->rank_ready && $pubRun->verified_at && $pubRun->verified_by && $pubRun->verified_source_revision === $pubRun->source_revision;
            $incomplete = ! $c->exam_subjects_count;
            $progress = $incomplete ? 'Subjects not configured' : (! $c->roster_confirmed_at ? 'Roster not finalized' : ($total === 0 ? 'No eligible batches' : null));
            $status = $blocked ? 'Recovery approval required' : ($published ? 'Published' : $exam->status);
            $rows[] = ['name' => $exam->name, 'class' => $c->classOffering->schoolClass->name, 'type' => $exam->examType->name, 'status' => $status, 'lifecycle' => $exam->status, 'marksStatus' => $progress ?? ($verified === $total ? 'Verified' : ($returned ? 'Returned' : ($submitted > $verified ? 'Awaiting verification' : ($draft ? 'Draft' : 'Pending')))), 'publicationStatus' => $published ? 'Published' : 'Not published', 'progress' => $progress, 'total' => $total, 'submitted' => $submitted, 'verified' => $verified, 'percent' => $total ? (int) floor(100 * $verified / $total) : null, 'url' => route('admin.examinations.show', $exam)];
            if ($blocked) {
                continue;
            }
            $workflow = route('admin.examinations.workflow', ['exam' => $exam->id, 'class' => $c->id]);
            $add = function ($text, $url) use (&$pending, $label) {
                $pending[] = ['label' => $label.': '.$text, 'url' => $url];
            };
            if ($exam->status === 'Draft') {
                if ($incomplete && ! $exam->configuration_locked_at) {
                    $add('Configure subjects', route('admin.examinations.show', $exam));
                } elseif (! $incomplete && $c->exam_subjects_count && ! $c->roster_confirmed_at) {
                    $add('Review roster preparation/finalization', $workflow);
                } elseif ($c->roster_confirmed_at) {
                    if ($c->unsymbolized_count) {
                        $add('Allocate missing symbols', $workflow);
                    }if ($scopes->pluck('exam_subject_id')->unique()->diff($scheduled)->isNotEmpty()) {
                        $add('Complete examination schedules', $workflow);
                    }
                }
            }
            if ($exam->status === 'Marks Entry' && $c->roster_confirmed_at && $total && ! $c->result_runs_count && ! $c->publications_count) {
                $url = route('admin.marks-entry', ['exam_id' => $exam->id, 'class_offering_id' => $c->class_offering_id]);
                if ($submitted < $total) {
                    $add($returned ? 'Correct returned / incomplete marks' : 'Complete pending marks', $url);
                }
                if ($submitted > $verified) {
                    $add('Review submitted marks awaiting verification', $url);
                }
            }
            $run = $runs->get($c->id, collect())->first();
            $current = $run && $run->source_revision === $c->source_revision && $run->configuration_revision === $c->configuration_revision && $run->roster_revision === $c->roster_revision && $run->grading_policy_id === $c->grading_policy_id;
            if ($exam->status === 'Processing' && $total && $verified === $total && ! $c->publications_count) {
                $url = route('admin.results', ['exam_id' => $exam->id, 'exam_class_id' => $c->id]);
                if (! $run) {
                    $add('Review verified marks for result processing', $url);
                } elseif ($current && $run->status === 'Complete' && $run->rank_ready) {
                    if (! $run->verified_at) {
                        $add('Review results awaiting verification', $url);
                    } elseif ($run->verified_source_revision === $c->source_revision) {
                        $add('Review verified results for publication', $url);
                    }
                }
            }
        }
        $unconfigured = $session ? Examination::where('session_id', $session->id)->whereDoesntHave('examClasses')->with('examType:id,name')->orderByDesc('id')->limit(5)->get() : collect();
        foreach ($unconfigured as $exam) {
            $rows[] = ['name' => $exam->name, 'class' => 'Not configured', 'type' => $exam->examType->name, 'status' => $exam->status, 'lifecycle' => $exam->status, 'marksStatus' => 'Not configured', 'publicationStatus' => 'Not published', 'progress' => 'Classes not configured', 'total' => 0, 'submitted' => 0, 'verified' => 0, 'percent' => null, 'url' => route('admin.examinations.show', $exam)];
            if ($exam->status === 'Draft' && ! $exam->configuration_locked_at) {
                $pending[] = ['label' => $exam->name.': Configure examination classes', 'url' => route('admin.examinations.show', $exam)];
            }
        }
        $activities = AuditEvent::whereIn('action', array_keys(self::ACTIVITIES))->with('actor:id,name')->orderByDesc('occurred_at')->orderByDesc('id')->limit(5)->get(['id', 'actor_id', 'action', 'occurred_at'])->map(fn ($e) => ['description' => self::ACTIVITIES[$e->action], 'actor' => $e->actor?->name ?? 'System', 'time' => $e->occurred_at->setTimezone('Asia/Kathmandu')->format('Y-m-d H:i').' NPT'])->all();
        $message = ! $session ? 'No Active academic session is configured.' : ($stats[3]['value'] === 0 ? 'No examinations are configured for the Active session.' : (collect($rows)->contains('status', 'Recovery approval required') ? 'Examination preparation is blocked pending approved recovery.' : (isset($rows[0]) ? $rows[0]['name'].' — '.$rows[0]['class'].': '.$rows[0]['lifecycle'].'. '.($rows[0]['progress'] ?? $rows[0]['verified'].'/'.$rows[0]['total'].' required batches verified.') : 'No examination records on this page.')));

        return ['showMarksAction' => collect($pending)->contains(fn ($t) => str_starts_with($t['url'], route('admin.marks-entry'))), 'showResultsAction' => collect($pending)->contains(fn ($t) => str_starts_with($t['url'], route('admin.results'))), 'hidePreviewNotice' => true, 'preview' => ['school' => SchoolProfile::whereKey(1)->value('name') ?? 'School profile not configured', 'year' => $session?->label ?? 'Not configured'], 'statistics' => $stats, 'examinations' => $rows, 'pendingWork' => array_slice($pending, 0, 10), 'activities' => $activities, 'statusMessage' => $message, 'pagination' => $classes];
    }
}
