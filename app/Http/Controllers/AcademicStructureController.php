<?php

namespace App\Http\Controllers;

use App\Authorization\AcademicRecordReads;
use App\Http\Requests\AcademicMasterRequest;
use App\Http\Requests\AcademicStructureIndexRequest;
use App\Http\Requests\TeacherAcademicScopeRequest;
use App\Models\AcademicSession;
use App\Models\SchoolClass;
use App\Models\SchoolProfile;
use App\Models\Subject;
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
        $sessions = AcademicSession::orderByDesc('id')->limit(100)->get();
        $sessionId = $filters['session_id'] ?? $sessions->firstWhere('status', 'Active')?->id ?? $sessions->first()?->id;
        $query = AcademicRecordReads::query(SchoolClass::class, $request->user())->where('session_id', $sessionId);
        if ($filters['search'] ?? null) {
            $query->whereRaw('LOCATE(?,name)>0', [$filters['search']]);
        }
        $classes = $query->with(['teacherAssignments' => fn ($assignments) => $assignments
            ->whereNull('subject_id')->where('status', 'Active')->orderBy('section_label')
            ->with('teacher:id,full_name,teacher_code')])->orderBy('display_order')->orderBy('id')->paginate(25)->withQueryString();

        return view('admin.classes', compact('classes', 'sessions', 'sessionId', 'filters') + ['preview' => ['school' => SchoolProfile::find(1)?->name ?? 'NATIJA', 'year' => $sessions->firstWhere('id', $sessionId)?->label ?? 'Not set']]);
    }

    public function edit(AcademicStructureIndexRequest $request, string $kind, string $master): View
    {
        abort_unless($kind === 'class', 404);
        $record = SchoolClass::findOrFail($master);
        Gate::authorize('update', $record);

        return $this->index($request)->with('editingMaster', $record);
    }

    public function save(AcademicMasterRequest $request, AcademicStructureWrites $writes, string $kind, ?string $master = null): RedirectResponse
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        $writes->master($request->user()->id, $request->session()->get('staff_auth_version'), $kind, $master === null ? null : (int) $master, $request->validated());

        return redirect()->route($kind === 'subject' ? 'admin.subjects' : 'admin.classes')->with('academicSaved', 'Academic record saved.');
    }

    public function teacherScope(TeacherAcademicScopeRequest $request): JsonResponse
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        $scope = $request->validated();
        $records = [];
        foreach (['classes' => SchoolClass::class, 'subjects' => Subject::class] as $key => $resource) {
            Gate::authorize('read-academic-records', [$resource, $scope]);
            $records[$key] = AcademicRecordReads::query($resource, $request->user(), $scope)->get();
        }

        return response()->json($records);
    }
}
