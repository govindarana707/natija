<?php

namespace App\Services\Academic;

use App\Models\AcademicSession;
use App\Models\AuditEvent;
use App\Models\ClassOffering;
use App\Models\Cohort;
use App\Models\SchoolClass;
use App\Models\SchoolProfile;
use App\Models\Section;
use App\Models\Subject;
use App\Models\SubjectOffering;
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
        abort_unless(in_array($kind, ['class', 'section', 'subject'], true), 403);
        $model = match ($kind) {
            'class' => SchoolClass::class, 'subject' => Subject::class, default => Section::class
        };
        try {
            return DB::transaction(function () use ($actorId, $version, $kind, $id, $data, $model): Model {
                $actor = $this->actor($actorId, $version, $model);
                $record = $id ? $model::whereKey($id)->lockForUpdate()->firstOrFail() : new $model;
                if ($id) {
                    Gate::forUser($actor)->authorize('update', $record);
                }
                $fields = $kind === 'subject' ? ['name', 'code', 'is_active'] : ($kind === 'class' ? ['name', 'display_order', 'is_active'] : ['name', 'is_active']);
                $before = $id ? $record->only($fields) : null;
                $name = Normalizer::normalize(trim($data['name']), Normalizer::FORM_C);
                $record->name = $name;
                if ($kind === 'subject') {
                    $record->code = mb_strtoupper(Normalizer::normalize(trim($data['code']), Normalizer::FORM_C));
                    if (mb_strlen($record->code) > 30) {
                        throw ValidationException::withMessages(['code' => 'The normalized code must not exceed 30 characters.'])->errorBag('subjectMaster');
                    }
                } else {
                    $record->name_normalized = mb_strtolower(preg_replace('/\s+/u', ' ', $name));
                }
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

    public function placement(int $actorId, int $version, ?int $offeringId, array $data): Model
    {
        try {
            return DB::transaction(function () use ($actorId, $version, $offeringId, $data): Model {
                $actor = $this->actor($actorId, $version, $offeringId ? Cohort::class : ClassOffering::class);
                $session = AcademicSession::whereKey($data['session_id'])->lockForUpdate()->firstOrFail();
                if (! in_array($session->status, ['Planned', 'Active'], true)) {
                    throw ValidationException::withMessages(['session_id' => 'Closed or archived sessions are immutable.']);
                }
                if ($offeringId === null) {
                    $class = SchoolClass::whereKey($data['class_id'])->lockForUpdate()->firstOrFail();
                    if (! $class->is_active) {
                        throw ValidationException::withMessages(['class_id' => 'Choose an active class master.']);
                    }
                    $offering = ClassOffering::forceCreate(['session_id' => $session->id, 'class_id' => $class->id, 'section_mode' => $data['section_mode'], 'status' => 'Active'])->refresh();
                    $this->audit($actor, $offering, 'offering_created', null, $offering->only(['session_id', 'class_id', 'section_mode', 'status']));
                    if ($offering->section_mode === 'Sectionless') {
                        $this->cohort($actor, $offering, null);
                    }

                    return $offering;
                }
                $offering = ClassOffering::whereKey($offeringId)->where('session_id', $session->id)->lockForUpdate()->firstOrFail();
                if ($offering->status !== 'Active') {
                    throw ValidationException::withMessages(['session_id' => 'This offering is closed.']);
                }
                $sectionId = isset($data['section_id']) ? (int) $data['section_id'] : null;
                if (($offering->section_mode === 'Sectionless') !== ($sectionId === null)) {
                    throw ValidationException::withMessages(['section_id' => 'The section must match the existing offering mode. Conversions are not available.']);
                }
                if ($sectionId !== null && ! Section::whereKey($sectionId)->lockForUpdate()->firstOrFail()->is_active) {
                    throw ValidationException::withMessages(['section_id' => 'Choose an active section master.']);
                }

                return $this->cohort($actor, $offering, $sectionId);
            }, 3);
        } catch (ValidationException $e) {
            throw $e->errorBag($offeringId === null ? 'offering' : 'cohort');
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) === 1062) {
                throw ValidationException::withMessages([$offeringId === null ? 'class_id' : 'section_id' => 'This session/class or offering/section scope already exists, including historical records.'])->errorBag($offeringId === null ? 'offering' : 'cohort');
            }
            throw $e;
        }
    }

    private function cohort(User $actor, ClassOffering $offering, ?int $sectionId): Cohort
    {
        $cohort = Cohort::forceCreate(['class_offering_id' => $offering->id, 'section_id' => $sectionId, 'status' => 'Active'])->refresh();
        $this->audit($actor, $cohort, 'cohort_created', null, $cohort->only(['class_offering_id', 'section_id', 'status']));

        return $cohort;
    }

    public function subjectOffering(int $actorId, int $version, array $data): Model
    {
        try {
            return DB::transaction(function () use ($actorId, $version, $data): Model {
                $actor = $this->actor($actorId, $version, SubjectOffering::class);
                $session = AcademicSession::whereKey($data['session_id'])->lockForUpdate()->firstOrFail();
                if (! in_array($session->status, ['Planned', 'Active'], true)) {
                    throw ValidationException::withMessages(['session_id' => 'Closed sessions are immutable.']);
                }
                $offering = ClassOffering::whereKey($data['class_offering_id'])->where('session_id', $session->id)->lockForUpdate()->firstOrFail();
                if ($offering->status !== 'Active') {
                    throw ValidationException::withMessages(['class_offering_id' => 'The class offering is closed.']);
                }
                $subject = Subject::whereKey($data['subject_id'])->lockForUpdate()->firstOrFail();
                if (! $subject->is_active) {
                    throw ValidationException::withMessages(['subject_id' => 'Choose an active subject.']);
                }
                $record = SubjectOffering::create(['class_offering_id' => $offering->id, 'subject_id' => $subject->id, 'requirement_kind' => $data['requirement_kind'], 'credit_hours' => $data['credit_hours']])->refresh();
                $this->audit($actor, $record, 'subject_offering_created', null, $record->only(['class_offering_id', 'subject_id', 'requirement_kind', 'credit_hours', 'is_active']));

                return $record;
            }, 3);
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) === 1062) {
                throw ValidationException::withMessages(['subject_id' => 'This subject is already offered in that class.']);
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
