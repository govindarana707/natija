<?php

namespace App\Http\Controllers;

use App\Models\Examination;
use App\Models\SchoolProfile;
use App\Services\Results\LookupIndex;
use App\Services\Results\PublicResultAccess;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class PublicResultController extends Controller
{
    private function page(?array $sheet = null, ?string $error = null, int $status = 200)
    {
        $school = SchoolProfile::find(1);
        $exams = Examination::whereHas('examClasses', fn ($q) => $q->whereNotNull('current_publication_id'))->orderByDesc('starts_on')->orderByDesc('id')->limit(100)->get(['code', 'name']);

        return response()->view('portal.published-results', compact('sheet', 'error', 'exams') + ['preview' => ['school' => $school?->name ?? 'NATIJA']], $status)->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer');
    }

    public function index()
    {
        return $this->page();
    }

    public function lookup(Request $request, LookupIndex $index, PublicResultAccess $access)
    {
        $request->session()->forget('result_access_token');
        $tuple = $index->canonical($request->input('examination'), $request->input('symbol'), $request->input('dob'));
        if (! $tuple || array_diff(array_keys($request->all()), ['_token', 'examination', 'symbol', 'dob'])) {
            return $this->page(error: PublicResultAccess::ERROR, status: 422);
        }
        // Persist the actual anonymous database session before inserting its FK-bound grant.
        abort_unless(config('session.driver') === 'database', 503, 'Result access requires database sessions.');
        $request->session()->save();
        try {
            $token = $access->issue($request->session()->getId(), $tuple);
        } catch (HttpExceptionInterface $exception) {
            if ($exception->getStatusCode() !== 404) {
                throw $exception;
            }

            return $this->page(error: PublicResultAccess::ERROR, status: 422);
        }
        $request->session()->put('result_access_token', $token);

        return redirect()->route('results.show')->header('Cache-Control', 'no-store, private');
    }

    public function show(Request $request, PublicResultAccess $access)
    {
        try {
            $sheet = $access->view($request->session()->getId(), (string) $request->session()->get('result_access_token', ''));
        } catch (HttpExceptionInterface $exception) {
            if ($exception->getStatusCode() !== 404) {
                throw $exception;
            }
            $request->session()->forget('result_access_token');

            return $this->page(error: PublicResultAccess::ERROR, status: 404);
        }

        return $this->page($sheet);
    }
}
