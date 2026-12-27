<?php

namespace App\Services\Academic;

use App\Models\AuditEvent;
use App\Models\SchoolClass;
use App\Models\SchoolProfile;
use App\Models\Section;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Normalizer;

class AcademicStructureWrites
{
    public function master(int $actorId, int $version, string $kind, ?int $id, array $data): Model
    {
        abort_unless(in_array($kind, ['class', 'section'], true), 403);
        $model = $kind === 'class' ? SchoolClass::class : Section::class;
        try {
            return DB::transaction(function () use ($actorId, $version, $kind, $id, $data, $model): Model {
                $actor = $this->actor($actorId, $version, $model);
                $record = $id ? $model::whereKey($id)->lockForUpdate()->firstOrFail() : new $model;
                if ($id) {
                    Gate::forUser($actor)->authorize('update', $record);
                }
                $fields = $kind === 'class' ? ['name', 'display_order', 'is_active'] : ['name', 'is_active'];
                $before = $id ? $record->only($fields) : null;
                $name = Normalizer::normalize(trim($data['name']), Normalizer::FORM_C);
                $record->name = $name;
                $record->name_normalized = mb_strtolower(preg_replace('/\s+/u', ' ', $name));
                if ($kind === 'class') {
                    $record->display_order = $data['display_order'] ?? 0;
                }
                $record->save();
                $record->refresh();
                $this->audit($actor, $record, $id ? 'master_updated' : 'master_created', $before, $record->only($fields));

                return $record;
            }, 3);
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) === 1062) {
                throw ValidationException::withMessages(['name' => 'This normalized master name already exists.'])->errorBag($kind.'Master');
            }
            throw $e;
        }
    }

    private function actor(int $id, int $version, string $resource): User
    {
        abort_unless(SchoolProfile::whereKey(1)->lockForUpdate()->first(), 409, 'Configure the school profile first.');
        $actor = User::whereKey($id)->lockForUpdate()->first();
        abort_unless($actor && $actor->auth_version === $version, 403);
        Gate::forUser($actor)->authorize('create', $resource);

        return $actor;
    }

    private function audit(User $actor, Model $record, string $action, ?array $before, array $after): void
    {
        AuditEvent::forceCreate(['actor_id' => $actor->id, 'actor_kind' => 'Staff', 'action' => 'academic.'.$action,
            'entity_type' => class_basename($record), 'entity_id' => $record->getKey(), 'correlation_id' => (string) Str::uuid(),
            'before_data' => $before, 'after_data' => $after, 'occurred_at' => now()]);
    }
}
