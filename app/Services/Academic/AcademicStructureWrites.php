<?php

namespace App\Services\Academic;

use App\Models\AcademicSession;
use App\Models\AuditEvent;
use App\Models\SchoolClass;
use App\Models\Subject;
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
        abort_unless(in_array($kind, ['class', 'subject'], true), 404);
        try {
            return DB::transaction(function () use ($actorId, $version, $kind, $id, $data) {
                $actor = SessionWriteGuard::actor($actorId, $version);
                $model = $kind === 'class' ? SchoolClass::class : Subject::class;
                Gate::forUser($actor)->authorize('create', $model);
                $record = $id ? $model::whereKey($id)->lockForUpdate()->firstOrFail() : new $model;
                if ($id) {
                    Gate::forUser($actor)->authorize('update', $record);
                    if ($kind === 'class') {
                        abort_unless($record->revision === (int) $data['expected_revision'], 409, 'Class changed.');
                    }
                }
                $before = $id ? $record->getAttributes() : null;
                $record->name = Normalizer::normalize(trim($data['name']), Normalizer::FORM_C);
                if ($kind === 'class') {
                    $session = AcademicSession::whereKey($data['session_id'])->lockForUpdate()->firstOrFail();
                    abort_unless(in_array($session->status, ['Planned', 'Active'], true), 409, 'Historical sessions are read-only.');
                    $record->session_id = $session->id;
                    $record->name_normalized = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $record->name)));
                    $record->section_mode = $data['section_mode'];
                    $record->display_order = $data['display_order'] ?? 0;
                } else {
                    $record->code = mb_strtoupper(Normalizer::normalize(trim($data['code']), Normalizer::FORM_C));
                    if (mb_strlen($record->code) > 30) {
                        throw ValidationException::withMessages(['code' => 'Normalized code must not exceed 30 characters.']);
                    }
                }
                if ($kind === 'class' && mb_strlen($record->name_normalized) > 60) {
                    throw ValidationException::withMessages(['name' => 'Normalized class name must not exceed 60 characters.']);
                }
                if ($id && ! $record->isDirty()) {
                    return $record->refresh();
                }
                if ($id && $kind === 'class') {
                    $record->revision++;
                }
                $record->save();
                AuditEvent::forceCreate(['actor_id' => $actor->id, 'actor_kind' => 'Staff', 'action' => $id ? 'academic.master_updated' : 'academic.master_created', 'entity_type' => class_basename($record), 'entity_id' => $record->id, 'correlation_id' => (string) Str::uuid(), 'before_data' => $before, 'after_data' => $record->getAttributes()]);

                return $record->refresh();
            }, 3);
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) === 1062) {
                throw ValidationException::withMessages(['name' => 'The normalized class name already exists in this session, or the subject code is already used.'])->errorBag($kind.'Master');
            }
            throw $e;
        }
    }
}
