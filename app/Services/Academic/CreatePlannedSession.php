<?php

namespace App\Services\Academic;

use App\Models\AcademicSession;
use App\Models\AuditEvent;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreatePlannedSession
{
    public function create(int $actorId, int $authVersion, array $data): AcademicSession
    {
        try {
            return DB::transaction(function () use ($actorId, $authVersion, $data): AcademicSession {
                // Users precede academic rows in the approved lock order. This serializes
                // account revocation with the authorization decision and resulting write.
                $actor = User::whereKey($actorId)->lockForUpdate()->first();
                abort_unless($actor && $actor->auth_version === $authVersion, 403);
                Gate::forUser($actor)->authorize('create', AcademicSession::class);
                $session = AcademicSession::forceCreate([
                    'label' => $data['label'], 'starts_on' => $data['starts_on'],
                    'ends_on' => $data['ends_on'], 'status' => 'Planned',
                ]);
                AuditEvent::forceCreate([
                    'actor_id' => $actor->id, 'actor_kind' => 'Staff', 'action' => 'academic.session_created',
                    'entity_type' => 'AcademicSession', 'entity_id' => $session->id,
                    'correlation_id' => (string) Str::uuid(), 'before_data' => null,
                    'after_data' => ['label' => $session->label, 'starts_on' => $session->starts_on->format('Y-m-d'),
                        'ends_on' => $session->ends_on->format('Y-m-d'), 'status' => 'Planned'],
                    'occurred_at' => now(),
                ]);

                return $session;
            }, 3);
        } catch (QueryException $error) {
            // The unique label also guards concurrent/repeated submissions after validation.
            if (($error->errorInfo[1] ?? null) === 1062) {
                throw ValidationException::withMessages(['label' => 'An academic session with this label already exists.'])
                    ->errorBag('sessionCreation');
            }
            throw $error;
        }
    }
}
