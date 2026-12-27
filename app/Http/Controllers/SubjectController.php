<?php

namespace App\Http\Controllers;

use App\Authorization\AcademicRecordReads;
use App\Http\Requests\SubjectOfferingRequest;
use App\Models\AcademicSession;
use App\Models\ClassOffering;
use App\Models\SchoolClass;
use App\Models\SchoolProfile;
use App\Models\Subject;
use App\Models\SubjectOffering;
use App\Services\Academic\AcademicStructureWrites;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class SubjectController extends Controller
{
    public function storeOffering(SubjectOfferingRequest $request, AcademicStructureWrites $writes): RedirectResponse
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        $writes->subjectOffering($request->user()->id, $request->session()->get('staff_auth_version'), $request->validated());

        return redirect()->route('admin.subjects')->with('academicSaved', 'Subject offering created.');
    }

    public function index(Request $request, ?Subject $subject = null): View
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        Gate::authorize('access-admin-portal');
        Gate::authorize('read-academic-records', [Subject::class]);
        if ($subject) {
            Gate::authorize('update', $subject);
        }
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:150'], 'session_id' => ['nullable', 'integer', 'min:1', 'exists:academic_sessions,id'], 'class_id' => ['nullable', 'integer', 'min:1', 'exists:classes,id'], 'offerings_page' => ['sometimes', 'integer', 'min:1', 'max:1000000'], 'page' => ['sometimes', 'integer', 'min:1', 'max:1000000']]);
        $q = AcademicRecordReads::query(Subject::class, $request->user());
        $total = (clone $q)->count();
        if ($filters['search'] ?? null) {
            $q->where(fn ($q) => $q->whereRaw('LOCATE(?,name)>0', [$filters['search']])->orWhereRaw('LOCATE(?,code)>0', [$filters['search']]));
        }
        if (($filters['session_id'] ?? null) || ($filters['class_id'] ?? null)) {
            $q->whereHas('subjectOfferings.classOffering', function ($q) use ($filters) {
                if ($filters['session_id'] ?? null) {
                    $q->where('session_id', $filters['session_id']);
                }
                if ($filters['class_id'] ?? null) {
                    $q->where('class_id', $filters['class_id']);
                }
            });
        }
        $subjects = $q->withCount('subjectOfferings')->orderBy('code')->orderBy('id')->paginate(15)->appends($filters);
        abort_if($subjects->currentPage() > $subjects->lastPage(), 404);

        $oq = AcademicRecordReads::query(SubjectOffering::class, $request->user());
        if ($filters['session_id'] ?? null) {
            $oq->whereHas('classOffering', fn ($q) => $q->where('session_id', $filters['session_id']));
        }
        if ($filters['class_id'] ?? null) {
            $oq->whereHas('classOffering', fn ($q) => $q->where('class_id', $filters['class_id']));
        }
        if ($filters['search'] ?? null) {
            $oq->whereHas('subject', fn ($q) => $q->where(fn ($q) => $q->whereRaw('LOCATE(?,name)>0', [$filters['search']])->orWhereRaw('LOCATE(?,code)>0', [$filters['search']])));
        }
        $offerings = $oq->with(['subject:id,code,name', 'classOffering:id,session_id,class_id', 'classOffering.session:id,label', 'classOffering.schoolClass:id,name'])->orderBy('class_offering_id')->orderBy('subject_id')->orderBy('id')->paginate(15, ['*'], 'offerings_page')->appends($filters);
        abort_if($offerings->currentPage() > $offerings->lastPage(), 404);
        $options = ['sessions' => AcademicRecordReads::query(AcademicSession::class, $request->user())->orderByDesc('id')->limit(100)->get(), 'classes' => AcademicRecordReads::query(SchoolClass::class, $request->user())->orderBy('display_order')->orderBy('id')->limit(100)->get(), 'subjects' => AcademicRecordReads::query(Subject::class, $request->user())->where('is_active', 1)->orderBy('code')->limit(100)->get(), 'classOfferings' => AcademicRecordReads::query(ClassOffering::class, $request->user())->with(['session:id,label', 'schoolClass:id,name'])->orderByDesc('id')->limit(100)->get()];

        return view('admin.subjects', ['options' => $options, 'offerings' => $offerings, 'subjects' => $subjects, 'total' => $total, 'filters' => $filters, 'editingKind' => $subject ? 'subject' : null, 'editingMaster' => $subject, 'preview' => ['school' => SchoolProfile::find(1)?->name ?? 'NATIJA', 'year' => AcademicSession::where('status', 'Active')->value('label') ?? 'Not set']]);
    }
}
