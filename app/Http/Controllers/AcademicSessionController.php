<?php

namespace App\Http\Controllers;

use App\Authorization\AcademicRecordReads;
use App\Http\Requests\AcademicSessionIndexRequest;
use App\Http\Requests\ActivateSessionRequest;
use App\Http\Requests\StoreAcademicSessionRequest;
use App\Models\AcademicSession;
use App\Models\SchoolProfile;
use App\Services\Academic\CloseAcademicSession;
use App\Services\Academic\CreatePlannedSession;
use App\Services\Academic\SessionLifecycle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class AcademicSessionController extends Controller
{
    public function close(Request $request, string $session, CloseAcademicSession $service): RedirectResponse
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        $data = $request->validate(['expected_updated_at' => ['required', 'string', 'max:26'], 'confirmed' => ['required', 'accepted'], 'reason' => ['required', 'string', 'max:500']]);
        abort_if(array_diff(array_keys($request->all()), ['_token', ...array_keys($data)]) !== [], 422);
        $service->apply($request->user()->id, $request->session()->get('staff_auth_version'), (int) $session, $data);

        return redirect()->route('admin.academic-sessions')->with('sessionCreated', 'Academic session closed after locked readiness checks.');
    }

    public function store(StoreAcademicSessionRequest $request, CreatePlannedSession $creator): RedirectResponse
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        $creator->create($request->user()->id, $request->session()->get('staff_auth_version'), $request->validated());

        return redirect()->route('admin.academic-sessions')->with('sessionCreated', 'Academic session created in Planned status.');
    }

    public function edit(AcademicSessionIndexRequest $request, AcademicSession $session): View
    {
        Gate::authorize('update', $session);

        return $this->index($request)->with('editingSession', $session);
    }

    public function update(StoreAcademicSessionRequest $request, AcademicSession $session, SessionLifecycle $lifecycle): RedirectResponse
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        $lifecycle->apply($request->user()->id, $request->session()->get('staff_auth_version'), $session->id, 'update', $request->validated());

        return redirect()->route('admin.academic-sessions')->with('sessionCreated', 'Planned session updated.');
    }

    public function activate(ActivateSessionRequest $request, AcademicSession $session, SessionLifecycle $lifecycle): RedirectResponse
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        $lifecycle->apply($request->user()->id, $request->session()->get('staff_auth_version'), $session->id, 'activate');

        return redirect()->route('admin.academic-sessions')->with('sessionCreated', 'Session activated.');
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
