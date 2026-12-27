<?php

namespace App\Services\Examinations;

use App\Models\AuditEvent;
use App\Models\ExamType;
use App\Models\SchoolProfile;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ExamTypes
{
    public function save(int $actorId, int $version, ?int $id, array $data): ExamType
    {
        try {
            return DB::transaction(function () use ($actorId, $version, $id, $data): ExamType {
                abort_unless(SchoolProfile::whereKey(1)->lockForUpdate()->first(), 409);
                $actor = User::whereKey($actorId)->lockForUpdate()->first();
                abort_unless($actor && $actor->auth_version === $version, 403);
                Gate::forUser($actor)->authorize('create', ExamType::class);
                $type = $id ? ExamType::whereKey($id)->lockForUpdate()->firstOrFail() : new ExamType;
                if ($id) {
                    Gate::forUser($actor)->authorize('update', $type);
                }
                $before = $id ? $type->only(['name', 'is_active']) : null;
                $name = \Normalizer::normalize(trim($data['name']), \Normalizer::FORM_C);
                $normalized = mb_strtolower(preg_replace('/\s+/u', ' ', $name));
                if (mb_strlen($name) > 60 || mb_strlen($normalized) > 60) {
                    throw ValidationException::withMessages(['name' => 'Normalized type name exceeds 60 characters.']);
                }
                $type->fill(['name' => $name, 'name_normalized' => $normalized])->save();
                $type->refresh();
                AuditEvent::forceCreate(['actor_id' => $actor->id, 'actor_kind' => 'Staff', 'action' => $id ? 'exam.type_updated' : 'exam.type_created', 'entity_type' => 'ExamType', 'entity_id' => $type->id, 'correlation_id' => (string) Str::uuid(), 'before_data' => $before, 'after_data' => $type->only(['name', 'is_active']), 'occurred_at' => now()]);

                return $type;
            }, 3);
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) === 1062) {
                throw ValidationException::withMessages(['name' => 'This examination type already exists.']);
            }
            throw $e;
        }
    }
}
