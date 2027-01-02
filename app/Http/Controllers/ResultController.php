<?php

namespace App\Http\Controllers;

use App\Models\AcademicSession;
use App\Models\ExamClass;
use App\Models\Examination;
use App\Models\SchoolProfile;
use App\Models\StudentResult;
use App\Services\Results\PublicationService;
use App\Services\Results\ResultDocument;
use App\Services\Results\ResultProcessingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ResultController extends Controller
{
    private function guard(): void
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        Gate::authorize('viewAny', StudentResult::class);
    }

    private function payload(Request $request, bool $verification = false): array
    {
        $rules = [];
        foreach (['exam_id', 'exam_class_id', 'expected_exam_revision', 'source_revision', 'configuration_revision', 'roster_revision'] as $key) {
            $rules[$key] = ['required', 'integer', 'min:1'];
        }
        $rules['return_section'] = ['nullable', 'string', 'max:40'];
        $rules['confirmed'] = ['required', 'accepted'];
        if ($verification) {
            $rules['reason'] = ['required', 'string', 'max:1000'];
        } else {
            $rules['request_key'] = ['required', 'uuid'];
        }
        $data = $request->validate($rules);
        abort_if(array_diff(array_keys($request->all()), ['_token', ...array_keys($rules)]) !== [], 422);

        return $data;
    }

    public function publication(Request $request, PublicationService $service)
    {
        $this->guard();
        $rules = [];
        foreach (['exam_id', 'exam_class_id', 'expected_exam_revision', 'source_revision', 'configuration_revision', 'roster_revision', 'grant_epoch', 'result_generation'] as $key) {
            $rules[$key] = ['required', 'integer', 'min:1'];
        }
        $rules['return_section'] = ['nullable', 'string', 'max:40'];
        $rules += ['withdrawal_category' => ['nullable', Rule::in(['incorrect', 'unauthorized', 'privacy'])], 'class_revision' => ['required', 'integer', 'min:1'], 'action' => ['required', Rule::in(['publish', 'withdraw'])], 'confirmed' => ['required', 'accepted'], 'reason' => ['required', 'string', 'max:1000'], 'backup_confirmed' => $request->input('action') === 'publish' ? ['required', 'accepted'] : ['sometimes', 'accepted'], 'backup_reference' => ['required_if:action,publish', 'nullable', 'string', 'regex:/\A[A-Za-z0-9][A-Za-z0-9._-]{0,99}\z/D']];
        $data = $request->validate($rules);
        abort_if(array_diff(array_keys($request->all()), ['_token', ...array_keys($rules)]) !== [], 422);
        $section = $data['return_section'] ?? null;
        unset($data['return_section']);
        $service->apply($request->user()->id, $request->session()->get('staff_auth_version'), (int) $data['exam_id'], (int) $data['exam_class_id'], $data);

        return redirect()->route('admin.results', ['exam_id' => $data['exam_id'], 'exam_class_id' => $data['exam_class_id'], 'section_label' => $section, 'result_generation' => $data['result_generation']])->with('resultsSaved', 'Publication status updated.');
    }

    public function process(Request $request, ResultProcessingService $service)
    {
        $this->guard();
        Gate::authorize('process', StudentResult::class);
        $data = $this->payload($request);
        $section = $data['return_section'] ?? null;
        unset($data['return_section']);
        $class = $service->process($request->user()->id, $request->session()->get('staff_auth_version'), (int) $data['exam_id'], (int) $data['exam_class_id'], $data);

        return redirect()->route('admin.results', ['exam_id' => $data['exam_id'], 'exam_class_id' => $data['exam_class_id'], 'section_label' => $section, 'result_generation' => $class->result_generation])->with('resultsSaved', 'Class results are ready for review.');
    }

    public function verify(Request $request, string $generation, ResultProcessingService $service)
    {
        $this->guard();
        $data = $this->payload($request, true);
        $section = $data['return_section'] ?? null;
        unset($data['return_section']);
        $service->verify($request->user()->id, $request->session()->get('staff_auth_version'), (int) $data['exam_id'], (int) $data['exam_class_id'], (int) $generation, $data);

        return redirect()->route('admin.results', ['exam_id' => $data['exam_id'], 'exam_class_id' => $data['exam_class_id'], 'section_label' => $section, 'result_generation' => $generation])->with('resultsSaved', 'Results verified. Publication requires confirmation.');
    }

    public function index(Request $request, ResultDocument $documents)
    {
        $this->guard();
        $filters = $request->validate(['exam_id' => ['nullable', 'integer', 'min:1'], 'exam_class_id' => ['nullable', 'integer', 'min:1'], 'result_generation' => ['nullable', 'integer', 'min:1'], 'section_label' => ['nullable', 'string', 'max:40'], 'page' => ['sometimes', 'integer', 'min:1', 'max:1000000'], 'merit_page' => ['sometimes', 'integer', 'min:1', 'max:1000000'], 'grade_sheet' => ['nullable', 'integer', 'min:1']]);
        $exams = Examination::orderByDesc('starts_on')->orderByDesc('id')->get(['id', 'name', 'code', 'status', 'configuration_locked_at', 'symbol_year_locked_at', 'result_system']);
        $exam = isset($filters['exam_id']) ? $exams->find($filters['exam_id']) : null;
        abort_if(isset($filters['exam_id']) && ! $exam, 404);
        $classes = ExamClass::with('schoolClass:id,name,section_mode')->orderBy('id')->get(['id', 'exam_id', 'class_id']);
        $sections = DB::table('exam_participants')->where('roster_status', 'Included')
            ->where('section_label', '<>', '')->distinct()->orderBy('section_label')->get(['exam_class_id', 'section_label'])->groupBy('exam_class_id');
        $options = $classes->map(fn ($item) => [
            'exam' => $item->exam_id, 'id' => $item->id, 'name' => $item->schoolClass->name,
            'sections' => $item->schoolClass->section_mode === 'Sectionless' ? []
                : $sections->get($item->id, collect())->pluck('section_label')->all(),
        ]);
        $class = null;
        $sectionLabels = [];
        $section = $filters['section_label'] ?? null;
        $records = $merit = $scope = $summary = null;
        if (isset($filters['exam_class_id'])) {
            abort_unless($exam, 422, 'Select an examination.');
            $class = $exam->examClasses()->with(['schoolClass:id,name,section_mode', 'session:id,status'])
                ->whereKey($filters['exam_class_id'])->firstOrFail();
            Gate::authorize('view', [StudentResult::class, $class]);
            $sectionLabels = $options->firstWhere('id', $class->id)['sections'];
            abort_if(filled($section) && ! in_array($section, $sectionLabels, true), 404);
            abort_if(isset($filters['result_generation']) && (! $class->hasOutput() || (int) $filters['result_generation'] !== $class->result_generation), 404);
            $scope = ['exam_id' => $exam->id, 'exam_class_id' => $class->id, 'expected_exam_revision' => $exam->revision,
                'source_revision' => $class->source_revision, 'configuration_revision' => $class->configuration_revision,
                'roster_revision' => $class->roster_revision, 'return_section' => $section];
            $summary = $this->readiness($class, $exam, $section);
            if ($class->hasOutput()) {
                $query = $class->studentResults()->when(filled($section), fn ($q) => $q->whereHas('participant', fn ($p) => $p->where('section_label', $section)));
                $summary['pass'] = (clone $query)->where('result_status', 'Pass')->count();
                $records = (clone $query)->orderBy('participant_id')->paginate(25)->appends(collect($filters)->except('grade_sheet')->all())->fragment('result-students');
                $summary['ng'] = $records->total() - $summary['pass'];
                $merit = $query->where('result_status', 'Pass')->whereNotNull('rank_number')
                    ->orderBy('rank_number')->orderByRaw("JSON_UNQUOTE(JSON_EXTRACT(document_snapshot,'$.identity.student_code'))")
                    ->paginate(25, ['*'], 'merit_page')->appends(collect($filters)->except('grade_sheet')->all())->fragment('merit');
                abort_if($records->currentPage() > $records->lastPage() || $merit->currentPage() > $merit->lastPage(), 404);
            }
        }

        $gradeSheet = null;
        if (isset($filters['grade_sheet'])) {
            abort_unless($exam?->result_system === 'GPA' && $records, 404);
            $record = $records->getCollection()->firstWhere('id', $filters['grade_sheet']);
            abort_unless($record, 404);
            $gradeSheet = $documents->project($record, 'Preview');
        }

        return view('admin.results', compact('exams', 'exam', 'options', 'class', 'sectionLabels', 'section', 'scope', 'records', 'merit', 'summary', 'gradeSheet') + [
            'requestKey' => Str::uuid()->toString(), 'hidePreviewNotice' => true,
            'preview' => ['school' => SchoolProfile::find(1)?->name ?? 'NATIJA', 'year' => AcademicSession::where('status', 'Active')->value('label') ?? 'Not set'],
        ]);
    }

    private function readiness(ExamClass $class, Examination $exam, ?string $section): array
    {
        $included = $class->participants()->where('roster_status', 'Included');
        $students = (clone $included)->when(filled($section), fn ($q) => $q->where('section_label', $section))->count();
        $roster = $included->selectRaw('COUNT(*) AS students, COUNT(symbol) AS assigned')->first();
        $subjects = $class->examSubjects()->count();
        $expected = $roster->students * $subjects;
        $verified = $class->marks()->where('status', 'Verified')->whereNull('correction_authorized_by')
            ->whereNotNull('reviewed_by')->whereNotNull('reviewed_at')->whereRaw("TRIM(review_reason) <> ''")
            ->whereNotNull('submitted_by')->whereNotNull('submitted_at')->whereNotNull('author_id')->whereNotNull('last_editor_id')
            ->whereHas('participant', fn ($q) => $q->where('roster_status', 'Included'))->count();

        $blocker = match (true) {
            ! $exam->configuration_locked_at || ! $subjects => 'Complete and lock the examination subjects.',
            ! $class->roster_confirmed_at => 'Finalize the class roster.',
            ! $roster->students => 'No students are included in the roster.',
            ! $exam->symbol_year_locked_at || $roster->assigned < $roster->students => 'Allocate symbols for every included student.',
            $verified !== $expected => 'Verify all marks for this class before processing.',
            default => null,
        };
        $action = null;
        if ($class->isPublished() && in_array($exam->status, ['Processing', 'Completed', 'Archived'], true)) {
            $action = 'withdraw';
        } elseif ($class->result_state === 'Withdrawn') {
            $blocker = 'Publication withdrawn. Public access has ended.';
        } elseif (! in_array($class->session->status, ['Planned', 'Active'], true)) {
            $blocker = 'This academic session is read-only.';
        } elseif ($exam->status !== 'Processing') {
            $blocker ??= 'Move the examination to Processing to continue.';
        } elseif ($class->hasOutput() && $class->processed_source_revision !== $class->source_revision) {
            $blocker = 'Marks have changed. Review the class before continuing.';
        } elseif (! $blocker) {
            $action = match ($class->result_state) {
                'Pending' => 'process',
                'Processed' => $class->verified_at ? null : 'verify',
                'Verified' => $class->verified_source_revision === $class->source_revision && ! $class->published_at ? 'publish' : null,
                default => null,
            };
            if ($action === 'publish' && SchoolProfile::whereKey(1)->value('lookup_maintenance')) {
                $blocker = 'Publication is paused during result lookup maintenance.';
                $action = null;
            }
        }

        return compact('students', 'expected', 'verified', 'action', 'blocker') + ['pass' => null, 'ng' => null];
    }
}
