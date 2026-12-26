<?php

namespace App\Http\Controllers;

use App\Authorization\AcademicRecordReads;
use App\Http\Requests\AcademicSessionIndexRequest;
use App\Http\Requests\StoreAcademicSessionRequest;
use App\Models\AcademicSession;
use App\Models\SchoolProfile;
use App\Services\Academic\CreatePlannedSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class AcademicSessionController extends Controller
{
    public function store(StoreAcademicSessionRequest $request, CreatePlannedSession $creator): RedirectResponse
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        $creator->create($request->user()->id, $request->session()->get('staff_auth_version'), $request->validated());

        return redirect()->route('admin.academic-sessions')->with('sessionCreated', 'Academic session created in Planned status.');
    }

    public function index(AcademicSessionIndexRequest $request): View
    {
        // The surrounding staff portal still contains local/testing-only previews.
        abort_unless(app()->environment(['local', 'testing']), 404);
        $filters = $request->validated();
        $query = AcademicRecordReads::query(AcademicSession::class, $request->user());
        $total = (clone $query)->count();
        if (($filters['search'] ?? '') !== '') {
            // Literal substring search: SQL LIKE wildcard characters have no special meaning.
            $query->whereRaw('LOCATE(?, label) > 0', [$filters['search']]);
        }
        if (($filters['status'] ?? '') !== '') {
            $query->where('status', $filters['status']);
        }
        $sessions = $query->orderByDesc('starts_on')->orderByDesc('id')->paginate(15)->appends($filters);
        abort_if($sessions->currentPage() > $sessions->lastPage(), 404);

        return view('admin.academic-sessions', [
            'sessions' => $sessions, 'totalSessions' => $total, 'filters' => $filters,
            'preview' => ['school' => SchoolProfile::find(1)?->name ?? 'NATIJA',
                'year' => AcademicSession::where('status', 'Active')->value('label') ?? 'Not set'],
        ]);
    }
}
