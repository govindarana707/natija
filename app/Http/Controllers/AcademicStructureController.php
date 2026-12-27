<?php

namespace App\Http\Controllers;

use App\Authorization\AcademicRecordReads;
use App\Http\Requests\AcademicMasterRequest;
use App\Http\Requests\AcademicStructureIndexRequest;
use App\Models\AcademicSession;
use App\Models\SchoolClass;
use App\Models\SchoolProfile;
use App\Models\Section;
use App\Services\Academic\AcademicStructureWrites;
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

        return view('admin.classes', ['classes' => $classes, 'sections' => $sections, 'totals' => $totals, 'filters' => $filters,
            'sessions' => AcademicRecordReads::query(AcademicSession::class, $request->user())->orderByDesc('starts_on')->orderByDesc('id')->limit(100)->get(),
            'preview' => ['school' => SchoolProfile::find(1)?->name ?? 'NATIJA', 'year' => AcademicSession::where('status', 'Active')->value('label') ?? 'Not set']]);
    }

    public function edit(AcademicStructureIndexRequest $request, string $kind, string $master): View
    {
        $model = $kind === 'class' ? SchoolClass::class : Section::class;
        $record = $model::findOrFail($master);
        Gate::authorize('update', $record);

        return $this->index($request)->with('editingKind', $kind)->with('editingMaster', $record);
    }

    public function save(AcademicMasterRequest $request, AcademicStructureWrites $writes, string $kind, ?string $master = null): RedirectResponse
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        $writes->master($request->user()->id, $request->session()->get('staff_auth_version'), $kind, $master === null ? null : (int) $master, $request->validated());

        return redirect()->route('admin.classes')->with('academicSaved', 'Academic master saved.');
    }
}
