<?php

namespace App\Http\Controllers;

use App\Models\AcademicSession;
use App\Models\Cohort;
use App\Models\Enrollment;
use App\Models\SchoolProfile;
use App\Services\Students\EnrollmentLifecycle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Gate;

class EnrollmentLifecycleController extends Controller
{
    private function guard(): void
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        Gate::authorize('create', Enrollment::class);
    }

    public function index(Request $request)
    {
        $this->guard();
        $filters = $request->validate(['session_id' => ['nullable', 'integer', 'min:1'], 'cohort_id' => ['nullable', 'integer', 'min:1'], 'page' => ['sometimes', 'integer', 'min:1', 'max:1000000']]);
        $entries = Enrollment::where('status', 'Active')->when($filters['session_id'] ?? null, fn ($q, $id) => $q->where('session_id', $id))->when($filters['cohort_id'] ?? null, fn ($q, $id) => $q->where('cohort_id', $id))->with('student', 'session', 'classOffering.schoolClass', 'cohort.section')->orderBy('session_id')->orderBy('id')->paginate(100)->withQueryString();
        abort_if($entries->currentPage() > $entries->lastPage(), 404);
        $cohorts = Cohort::where('status', 'Active')->whereHas('classOffering', fn ($q) => $q->where('status', 'Active')->whereHas('session', fn ($s) => $s->whereIn('status', ['Planned', 'Active'])))->with('section', 'classOffering.schoolClass', 'classOffering.session')->orderBy('class_offering_id')->orderBy('id')->limit(500)->get();

        return view('admin.enrollment-lifecycle', compact('entries', 'cohorts') + ['preview' => ['school' => SchoolProfile::find(1)?->name ?? 'NATIJA', 'year' => AcademicSession::where('status', 'Active')->value('label') ?? 'Not set']]);
    }

    public function preview(Request $request, EnrollmentLifecycle $service)
    {
        $this->guard();
        $data = $request->validate(['operation' => ['required', 'in:transfer,promotion,repetition,completion,graduation'], 'request_key' => ['required', 'uuid'], 'reason' => ['required', 'string', 'max:500'], 'cohort_id' => ['nullable', 'integer', 'min:1'], 'starts_on' => ['nullable', 'date_format:Y-m-d'], 'entries' => ['required', 'array', 'min:1', 'max:100'], 'entries.*' => ['array:enrollment_id,expected_revision,configuration_revision,roll_mode,roll_number'], 'entries.*.enrollment_id' => ['required', 'integer', 'distinct', 'min:1'], 'entries.*.expected_revision' => ['required', 'integer', 'min:1'], 'entries.*.configuration_revision' => ['required', 'integer', 'min:1'], 'entries.*.roll_mode' => ['required', 'in:Manual,Automatic'], 'entries.*.roll_number' => ['nullable', 'string', 'regex:/\A[1-9][0-9]{0,3}\z/D']]);
        abort_if(array_diff(array_keys($request->all()), ['_token', ...array_keys($data)]) !== [], 422);
        abort_if(in_array($data['operation'], ['completion', 'graduation'], true) && (! empty($data['cohort_id']) || ! empty($data['starts_on'])), 422, 'Terminal dispositions have no destination.');
        abort_if($data['operation'] === 'transfer' && ! empty($data['starts_on']), 422, 'Transfer start is the server Kathmandu date.');
        if (in_array($data['operation'], ['promotion', 'repetition'], true)) {
            abort_unless(! empty($data['starts_on']), 422, 'Destination start date is required.');
        }
        $data['entries'] = array_values($data['entries']);
        usort($data['entries'], fn ($a, $b) => (int) $a['enrollment_id'] <=> (int) $b['enrollment_id']);
        foreach ($data['entries'] as &$row) {
            foreach (['enrollment_id', 'expected_revision', 'configuration_revision'] as $key) {
                $row[$key] = (int) $row[$key];
            }
            abort_if($row['roll_mode'] === 'Manual' && empty($row['roll_number']), 422, 'Manual roll required.');
            abort_if($row['roll_mode'] === 'Automatic' && ! empty($row['roll_number']), 422, 'Automatic allocation cannot accept a manual roll.');
        } unset($row);
        $outcome = $service->execute($request->user()->id, $request->session()->get('staff_auth_version'), $data, true);
        $token = Crypt::encryptString(json_encode(['actor' => $request->user()->id, 'auth_version' => $request->session()->get('staff_auth_version'), 'issued' => now()->timestamp, 'data' => $data], JSON_THROW_ON_ERROR));

        return view('admin.enrollment-lifecycle-confirm', compact('outcome', 'token') + ['preview' => ['school' => SchoolProfile::find(1)?->name ?? 'NATIJA', 'year' => 'Lifecycle preview']]);
    }

    public function apply(Request $request, EnrollmentLifecycle $service)
    {
        $this->guard();
        $data = $request->validate(['preview_token' => ['required', 'string', 'max:100000'], 'confirmed' => ['required', 'accepted']]);
        abort_if(array_diff(array_keys($request->all()), ['_token', ...array_keys($data)]) !== [], 422);
        try {
            $preview = json_decode(Crypt::decryptString($data['preview_token']), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            abort(422, 'Invalid preview.');
        }
        abort_unless($preview['actor'] === $request->user()->id && $preview['auth_version'] === $request->session()->get('staff_auth_version') && $preview['issued'] <= now()->timestamp && $preview['issued'] > now()->subMinutes(15)->timestamp, 409, 'Preview expired or belongs to another account/session version.');
        $service->execute($request->user()->id, $request->session()->get('staff_auth_version'), $preview['data']);

        return redirect()->route('admin.enrollment-lifecycle')->with('lifecycleSaved', 'Confirmed lifecycle operation committed atomically.');
    }
}
