<?php

namespace App\Services\Academic;

use App\Models\AcademicSession;
use App\Models\AuditEvent;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SessionLifecycle
{
    public function apply(int $actorId, int $version, int $id, string $operation, array $data = []): void
    {
        try {
            DB::transaction(function () use ($actorId, $version, $id, $operation, $data): void {
                $actor = SessionWriteGuard::actor($actorId, $version);
                $session = AcademicSession::whereKey($id)->lockForUpdate()->firstOrFail();
                abort_unless(in_array($operation, ['update', 'activate'], true), 403);
                Gate::forUser($actor)->authorize($operation, $session);
                $before = $this->snapshot($session);
                if ($operation === 'update') {
                    if ($session->classOfferings()->exists() || $session->examinations()->exists()) {
                        throw ValidationException::withMessages(['label' => 'Referenced sessions cannot be edited through ordinary operations.'])->errorBag('sessionCreation');
                    }
                    SessionWriteGuard::dates($data, $session->id);
                    $session->fill(array_intersect_key($data, array_flip(['label', 'starts_on', 'ends_on'])))->save();
                } else {
                    if (AcademicSession::where('status', 'Active')->exists()) {
                        throw ValidationException::withMessages(['confirmation' => 'Another session is Active. It will never be closed automatically.']);
                    }
                    $session->status = 'Active';
                    $session->save();
                }
                AuditEvent::forceCreate(['actor_id' => $actor->id, 'actor_kind' => 'Staff',
                    'action' => 'academic.session_'.$operation, 'entity_type' => 'AcademicSession', 'entity_id' => $id,
                    'correlation_id' => (string) Str::uuid(), 'before_data' => $before,
                    'after_data' => $this->snapshot($session), 'occurred_at' => now()]);
            }, 3);
        } catch (QueryException $error) {
            if (($error->errorInfo[1] ?? null) === 1062) {
                throw ValidationException::withMessages(['label' => 'The session label or Active session scope is already in use.'])->errorBag('sessionCreation');
            }
            throw $error;
        }
    }

    private function snapshot(AcademicSession $session): array
    {
        return ['label' => $session->label, 'starts_on' => $session->starts_on->format('Y-m-d'),
            'ends_on' => $session->ends_on->format('Y-m-d'), 'status' => $session->status];
    }
}
