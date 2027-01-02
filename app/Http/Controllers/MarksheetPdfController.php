<?php

namespace App\Http\Controllers;

use App\Models\SchoolProfile;
use App\Models\StudentResult;
use App\Models\User;
use App\Services\Results\ClassTeacherResults;
use App\Services\Results\MarksheetPdf;
use App\Services\Results\PublicResultAccess;
use App\Services\Results\ResultDocument;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class MarksheetPdfController extends Controller
{
    private function response(string $bytes)
    {
        return response($bytes)->header('Content-Type', 'application/pdf')->header('Content-Disposition', 'attachment; filename="NATIJA-marksheet.pdf"')->header('Cache-Control', 'no-store, private')->header('Referrer-Policy', 'no-referrer')->header('X-Content-Type-Options', 'nosniff');
    }

    public function student(Request $request, PublicResultAccess $access, MarksheetPdf $pdf)
    {
        $session = $request->session()->getId();
        $token = (string) $request->session()->get('result_access_token', '');
        $sheet = $access->view($session, $token);
        $bytes = $pdf->render($sheet);
        // Rendering is outside SQL locks; recheck expiry/replacement/withdrawal immediately before delivery.
        $access->view($session, $token);

        return $this->response($bytes);
    }

    public function teacher(Request $request, string $assignment, string $result, ClassTeacherResults $access, ResultDocument $documents, MarksheetPdf $pdf)
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        abort_if($request->query(), 422);
        $read = function () use ($request, $access, $assignment, $result) {
            SchoolProfile::whereKey(1)->lockForUpdate()->firstOrFail();
            $actor = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            abort_unless($actor->auth_version === $request->session()->get('staff_auth_version'), 403);

            return $access->published($actor, (int) $assignment, (int) $result);
        };
        $record = DB::transaction($read, 3);
        $bytes = $pdf->render($documents->project($record));
        // Handoff, withdrawal and republication can all happen during rendering.
        DB::transaction(function () use ($read, $record) {
            $live = $read();
            abort_unless($live->examClass->grant_epoch === $record->examClass->grant_epoch
                && hash_equals($record->document_digest, $live->document_digest), 409);
        }, 3);

        return $this->response($bytes);
    }

    public function admin(Request $request, int $result, ResultDocument $documents, MarksheetPdf $pdf)
    {
        abort_unless(app()->environment(['local', 'testing']), 404);
        $sheet = DB::transaction(function () use ($request, $result, $documents) {
            SchoolProfile::whereKey(1)->lockForUpdate()->firstOrFail();
            $actor = User::whereKey($request->user()->id)->lockForUpdate()->firstOrFail();
            abort_unless($actor->auth_version === $request->session()->get('staff_auth_version'), 403);
            $record = StudentResult::findOrFail($result);
            $class = $record->examClass;
            Gate::forUser($actor)->authorize('view', [StudentResult::class, $class]);
            abort_unless($class->hasOutput(), 409, 'Processed output required.');

            return $documents->project($record, strtoupper($class->result_state));

        });

        return $this->response($pdf->render($sheet));
    }
}
