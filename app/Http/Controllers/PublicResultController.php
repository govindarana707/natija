<?php

namespace App\Http\Controllers;

use App\Models\Examination;
use App\Models\SchoolProfile;
use App\Services\Results\LookupIndex;
use App\Services\Results\PublicResultAccess;
use App\Services\Results\SessionGrants;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class PublicResultController extends Controller
{
    private function page(?array $sheet = null, ?string $error = null, int $status = 200)
    {
        if ($sheet) {
            $schoolName = $sheet['school']['name'];
            $exams = collect();
        } else {
            $schoolName = SchoolProfile::find(1)?->name ?? 'NATIJA';
            $exams = Examination::whereHas('examClasses', fn ($q) => $q->where('result_state', 'Published'))->orderByDesc('starts_on')->orderByDesc('id')->limit(100)->get(['code', 'name']);
        }

        return response()->view('portal.published-results', compact('sheet', 'error', 'exams') + ['preview' => ['school' => $schoolName]], $status)->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }

    public function index()
    {
        return $this->page();
    }

    public function lookup(Request $request, LookupIndex $index, PublicResultAccess $access)
    {
        abort_unless(config('session.driver') === 'database', 503, 'Result access requires database sessions.');
        $request->session()->forget('result_access_token');
        DB::table('sessions')->where('id', $request->session()->getId())
            ->update(SessionGrants::EMPTY_FIELDS);
        $tuple = $index->canonical($request->input('examination'), $request->input('symbol'), $request->input('dob'));
        if (! $tuple || array_diff(array_keys($request->all()), ['_token', 'examination', 'symbol', 'dob'])) {
            return $this->page(error: PublicResultAccess::ERROR, status: 422);
        }
        // Persist the actual anonymous database session before attaching the result grant.
        if (! DB::table('sessions')->where('id', $request->session()->getId())->exists()) {
            $request->session()->save();
        }
        try {
            $access->issue($request->session()->getId(), $tuple);
        } catch (HttpExceptionInterface $exception) {
            if ($exception->getStatusCode() !== 404) {
                throw $exception;
            }

            return $this->page(error: PublicResultAccess::ERROR, status: 422);
        }

        return redirect()->route('results.show')->header('Cache-Control', 'no-store, private');
    }

    public function show(Request $request, PublicResultAccess $access)
    {
        try {
            $id = $request->session()->getId();
            $token = (string) $request->session()->get('result_access_token', '');
            $response = $this->page($access->view($id, $token));
            $access->view($id, $token);

            return $response;
        } catch (HttpExceptionInterface $exception) {
            if ($exception->getStatusCode() !== 404) {
                throw $exception;
            }
            $request->session()->forget('result_access_token');

            return $this->page(error: PublicResultAccess::ERROR, status: 404);
        }
    }
}
