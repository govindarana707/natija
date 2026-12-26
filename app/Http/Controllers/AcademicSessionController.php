<?php

namespace App\Http\Controllers;

use App\Authorization\AcademicRecordReads;
use App\Http\Requests\AcademicSessionIndexRequest;
use App\Models\AcademicSession;
use App\Models\SchoolProfile;
use Illuminate\View\View;

class AcademicSessionController extends Controller
{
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
