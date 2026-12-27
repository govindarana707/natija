<?php

namespace App\Http\Controllers;

use App\Authorization\AcademicRecordReads;
use App\Models\AcademicSession;
use App\Models\SchoolProfile;
use App\Models\Subject;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class SubjectController extends Controller
{
    public function index(Request $request, ?Subject $subject = null): View
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        Gate::authorize('access-admin-portal');
        Gate::authorize('read-academic-records', [Subject::class]);
        if ($subject) {
            Gate::authorize('update', $subject);
        }
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:150'], 'page' => ['sometimes', 'integer', 'min:1', 'max:1000000']]);
        $q = AcademicRecordReads::query(Subject::class, $request->user());
        $total = (clone $q)->count();
        if ($filters['search'] ?? null) {
            $q->where(fn ($q) => $q->whereRaw('LOCATE(?,name)>0', [$filters['search']])->orWhereRaw('LOCATE(?,code)>0', [$filters['search']]));
        }
        $subjects = $q->withCount('subjectOfferings')->orderBy('code')->orderBy('id')->paginate(15)->appends($filters);
        abort_if($subjects->currentPage() > $subjects->lastPage(), 404);

        return view('admin.subjects', ['subjects' => $subjects, 'total' => $total, 'filters' => $filters, 'editingKind' => $subject ? 'subject' : null, 'editingMaster' => $subject, 'preview' => ['school' => SchoolProfile::find(1)?->name ?? 'NATIJA', 'year' => AcademicSession::where('status', 'Active')->value('label') ?? 'Not set']]);
    }
}
