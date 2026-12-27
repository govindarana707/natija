<?php

namespace App\Http\Controllers;

use App\Http\Requests\ExamTypeRequest;
use App\Models\AcademicSession;
use App\Models\ExamType;
use App\Models\SchoolProfile;
use App\Services\Examinations\ExamTypes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ExamTypeController extends Controller
{
    public function index(Request $request, ?string $type = null): View
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        Gate::authorize('viewAny', ExamType::class);
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:60'], 'page' => ['sometimes', 'integer', 'min:1', 'max:1000000']]);
        $query = ExamType::select(['id', 'name', 'is_active']);
        $total = (clone $query)->count();
        if ($filters['search'] ?? null) {
            $query->whereRaw('LOCATE(?,name)>0', [$filters['search']]);
        }$types = $query->withCount('examinations')->orderBy('name')->orderBy('id')->paginate(15)->appends($filters);
        abort_if($types->currentPage() > $types->lastPage(), 404);
        $editing = $type ? ExamType::select(['id', 'name', 'is_active'])->findOrFail($type) : null;
        if ($editing) {
            Gate::authorize('update', $editing);
        }

        return view('admin.exam-types', compact('types', 'total', 'filters', 'editing') + ['preview' => ['school' => SchoolProfile::find(1)?->name ?? 'NATIJA', 'year' => AcademicSession::where('status', 'Active')->value('label') ?? 'Not set']]);
    }

    public function save(ExamTypeRequest $request, ExamTypes $service, ?string $type = null): RedirectResponse
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        $service->save($request->user()->id, $request->session()->get('staff_auth_version'), $type === null ? null : (int) $type, $request->validated());

        return redirect()->route('admin.exam-types')->with('examSaved','Examination type saved.');
    }
}
