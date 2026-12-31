<?php

namespace App\Http\Controllers;

use App\Authorization\AcademicRecordReads;
use App\Models\AcademicSession;
use App\Models\SchoolProfile;
use App\Models\Subject;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class SubjectController extends Controller
{
    public function index(Request $request)
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        Gate::authorize('read-academic-records', [Subject::class]);
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:150'], 'page' => ['sometimes', 'integer', 'min:1', 'max:1000000']]);
        $subjects = AcademicRecordReads::query(Subject::class, $request->user())->when($filters['search'] ?? null, fn ($q, $v) => $q->where(fn ($q) => $q->whereRaw('LOCATE(?,name)>0', [$v])->orWhereRaw('LOCATE(?,code)>0', [$v])))->orderBy('name')->paginate(25)->withQueryString();

        return view('admin.subjects', compact('subjects', 'filters') + ['preview' => ['school' => SchoolProfile::find(1)?->name ?? 'NATIJA', 'year' => AcademicSession::where('status', 'Active')->value('label') ?? 'Not set']]);
    }

    public function edit(Request $request, string $subject)
    {
        $record = Subject::findOrFail($subject);
        Gate::authorize('update', $record);

        return $this->index($request)->with('editingMaster', $record);
    }
}
