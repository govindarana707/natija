<?php

namespace App\Http\Controllers;

use App\Authorization\AcademicRecordReads;
use App\Http\Requests\AcademicMasterRequest;
use App\Http\Requests\AcademicPlacementRequest;
use App\Http\Requests\AcademicStructureIndexRequest;
use App\Http\Requests\TeacherAcademicScopeRequest;
use App\Models\AcademicSession;
use App\Models\ClassOffering;
use App\Models\Cohort;
use App\Models\SchoolClass;
use App\Models\SchoolProfile;
use App\Models\Section;
use App\Models\Subject;
use App\Models\SubjectOffering;
use App\Services\Academic\AcademicStructureWrites;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class AcademicStructureController extends Controller
{
    public function index(AcademicStructureIndexRequest $request): View
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        $filters = $request->validated();
        $classes = AcademicRecordReads::query(SchoolClass::class, $request->user());
        $sections = AcademicRecordReads::query(Section::class, $request->user());
        $totals = ['classes' => (clone $classes)->count(), 'sections' => (clone $sections)->count()];
        foreach ([$classes, $sections] as $query) {
            if (($filters['search'] ?? '') !== '') {
                $query->whereRaw('LOCATE(?, name) > 0', [$filters['search']]);
            }
        }
        if ($filters['session_id'] ?? null) {
            $classes->whereHas('classOfferings', fn ($q) => $q->where('session_id', $filters['session_id']));
            $sections->whereHas('cohorts.classOffering', fn ($q) => $q->where('session_id', $filters['session_id']));
        }
        $classes = $classes->withCount('classOfferings')->orderBy('display_order')->orderBy('id')->paginate(15, ['*'], 'classes_page')->appends($filters);
        $sections = $sections->withCount('cohorts')->orderBy('name_normalized')->orderBy('id')->paginate(15, ['*'], 'sections_page')->appends($filters);
        abort_if($classes->currentPage() > $classes->lastPage() || $sections->currentPage() > $sections->lastPage(), 404);

        $offerings = AcademicRecordReads::query(ClassOffering::class, $request->user());
        $cohorts = AcademicRecordReads::query(Cohort::class, $request->user());
        $totals['offerings'] = (clone $offerings)->count();
        $totals['cohorts'] = (clone $cohorts)->count();
        if ($filters['session_id'] ?? null) {
            $offerings->where('session_id', $filters['session_id']);
            $cohorts->whereHas('classOffering', fn ($q) => $q->where('session_id', $filters['session_id']));
        }
        if (($filters['search'] ?? '') !== '') {
            $offerings->where(fn ($q) => $q->whereHas('schoolClass', fn ($c) => $c->whereRaw('LOCATE(?, name) > 0', [$filters['search']]))
                ->orWhereHas('cohorts.section', fn ($c) => $c->whereRaw('LOCATE(?, name) > 0', [$filters['search']])));
            $cohorts->where(fn ($q) => $q->whereHas('classOffering.schoolClass', fn ($c) => $c->whereRaw('LOCATE(?, name) > 0', [$filters['search']]))
                ->orWhereHas('section', fn ($c) => $c->whereRaw('LOCATE(?, name) > 0', [$filters['search']])));
        }
        $offerings = $offerings->with(['session:id,label,status', 'schoolClass:id,name'])->withCount('cohorts')->orderByDesc('session_id')->orderBy('class_id')->orderBy('id')->paginate(15, ['*'], 'offerings_page')->appends($filters);
        $cohorts = $cohorts->with(['section:id,name', 'classOffering:id,session_id,class_id,section_mode,status', 'classOffering.session:id,label', 'classOffering.schoolClass:id,name'])->orderBy('class_offering_id')->orderBy('section_key')->orderBy('id')->paginate(15, ['*'], 'cohorts_page')->appends($filters);
        abort_if($offerings->currentPage() > $offerings->lastPage() || $cohorts->currentPage() > $cohorts->lastPage(), 404);

        // Selector catalogues are independent of the session filter: a new session
        // has no offerings yet, but must still be able to select existing masters.
        $classChoices = AcademicRecordReads::query(SchoolClass::class, $request->user())->where('is_active', 1);
        $sectionChoices = AcademicRecordReads::query(Section::class, $request->user())->where('is_active', 1);
        foreach ([$classChoices, $sectionChoices] as $query) {
            if (($filters['search'] ?? '') !== '') {
                $query->whereRaw('LOCATE(?, name) > 0', [$filters['search']]);
            }
        }
        $sessionChoices = AcademicRecordReads::query(AcademicSession::class, $request->user())->orderByDesc('starts_on')->orderByDesc('id')->limit(100)->get();
        if (($filters['session_id'] ?? null) && ! $sessionChoices->contains('id', $filters['session_id'])) {
            $sessionChoices->prepend(AcademicRecordReads::query(AcademicSession::class, $request->user())->findOrFail($filters['session_id']));
        }

        return view('admin.classes', ['offerings' => $offerings, 'cohorts' => $cohorts, 'classes' => $classes, 'sections' => $sections, 'totals' => $totals, 'filters' => $filters,
            'sessions' => $sessionChoices,
            'classChoices' => $classChoices->orderBy('display_order')->orderBy('id')->limit(100)->get(),
            'sectionChoices' => $sectionChoices->orderBy('name_normalized')->orderBy('id')->limit(100)->get(),
            'preview' => ['school' => SchoolProfile::find(1)?->name ?? 'NATIJA', 'year' => AcademicSession::where('status', 'Active')->value('label') ?? 'Not set']]);
    }

    public function edit(AcademicStructureIndexRequest $request, string $kind, string $master): View
    {
        $model = $kind === 'class' ? SchoolClass::class : Section::class;
        $record = $model::findOrFail($master);
        Gate::authorize('update', $record);

        return $this->index($request)->with('editingKind', $kind)->with('editingMaster', $record);
    }

    public function placement(AcademicPlacementRequest $request, AcademicStructureWrites $writes, ?string $offering = null): RedirectResponse
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        $writes->placement($request->user()->id, $request->session()->get('staff_auth_version'), $offering === null ? null : (int) $offering, $request->validated());

        return redirect()->route('admin.classes')->with('academicSaved', 'Academic scope created.');
    }

    public function teacherScope(TeacherAcademicScopeRequest $request): JsonResponse
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        $scope = $request->validated();
        $records = [];
        foreach (['classes' => SchoolClass::class, 'sections' => Section::class, 'offerings' => ClassOffering::class, 'cohorts' => Cohort::class, 'subjects' => Subject::class, 'subject_offerings' => SubjectOffering::class] as $key => $resource) {
            Gate::authorize('read-academic-records', [$resource, $scope]);
            $records[$key] = AcademicRecordReads::query($resource, $request->user(), $scope)->get();
        }

        return response()->json($records);
    }

    public function save(AcademicMasterRequest $request, AcademicStructureWrites $writes, string $kind, ?string $master = null): RedirectResponse
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        $writes->master($request->user()->id, $request->session()->get('staff_auth_version'), $kind, $master === null ? null : (int) $master, $request->validated());

        return redirect()->route($kind === 'subject' ? 'admin.subjects' : 'admin.classes')->with('academicSaved', 'Academic master saved.');
    }
}
