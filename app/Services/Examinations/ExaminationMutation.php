<?php

namespace App\Services\Examinations;

use App\Models\AcademicSession;
use App\Models\AuditEvent;
use App\Models\ClassOffering;
use App\Models\Cohort;
use App\Models\Examination;
use App\Models\SchoolProfile;
use App\Models\Student;
use App\Models\SubjectOffering;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class ExaminationMutation
{
    public function run(int $actorId, int $version, int $examId, ?int $revision, callable $operation, bool $allowHistoricalSession = false): void
    {
        DB::transaction(function () use ($actorId, $version, $examId, $revision, $operation, $allowHistoricalSession): void {
            abort_unless(SchoolProfile::whereKey(1)->lockForUpdate()->first(), 409);
            $actor = User::whereKey($actorId)->lockForUpdate()->first();
            abort_unless($actor && $actor->auth_version === $version, 403);
            Gate::forUser($actor)->authorize('viewAny', Examination::class);
            $hint = Examination::findOrFail($examId);
            Student::whereIn('id', DB::table('enrollments')->where('session_id', $hint->session_id)->select('student_id'))->orderBy('id')->lockForUpdate()->get(['id']);
            $session = AcademicSession::whereKey($hint->session_id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($session->status, $allowHistoricalSession ? ['Planned', 'Active', 'Completed', 'Archived'] : ['Planned', 'Active'], true), 409, 'Historical sessions are read-only.');
            $offerings = ClassOffering::where('session_id', $session->id)->orderBy('id')->lockForUpdate()->get(['id']);
            Cohort::whereIn('class_offering_id', $offerings->pluck('id'))->orderBy('id')->lockForUpdate()->get(['id']);
            SubjectOffering::whereIn('class_offering_id', $offerings->pluck('id'))->orderBy('id')->lockForUpdate()->get(['id']);
            $exam = Examination::whereKey($examId)->lockForUpdate()->firstOrFail();
            abort_unless($exam->session_id === $session->id && ($revision === null || $exam->revision === $revision), 409, 'Examination changed. Refresh before retrying.');
            if ($operation($exam, $actor) !== false) {
                $exam->revision++;
                $exam->save();
            }
        }, 3);
    }

    public function audit(User $actor, string $action, string $type, int $id, array $data): void
    {
        AuditEvent::forceCreate(['actor_id' => $actor->id, 'actor_kind' => 'Staff', 'action' => $action, 'entity_type' => $type, 'entity_id' => $id, 'correlation_id' => (string) Str::uuid(), 'before_data' => null, 'after_data' => $data, 'occurred_at' => now()]);
    }
}
