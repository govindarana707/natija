<?php

namespace App\Services\Examinations;

use App\Models\AcademicSession;
use App\Models\AuditEvent;
use App\Models\ClassOffering;
use App\Models\ExamClass;
use App\Models\Examination;
use App\Models\ExamType;
use App\Models\GradingPolicy;
use App\Models\IdentifierSequence;
use App\Models\SchoolProfile;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreateExamination
{
    public function create(int $actorId, int $version, array $data): Examination
    {
        try {
            return DB::transaction(function () use ($actorId, $version, $data) {
                abort_unless(SchoolProfile::whereKey(1)->lockForUpdate()->first(), 409, 'Configure the school first.');
                $actor = User::whereKey($actorId)->lockForUpdate()->first();
                abort_unless($actor && $actor->auth_version === $version, 403);
                Gate::forUser($actor)->authorize('create', Examination::class);
                $session = AcademicSession::whereKey($data['session_id'])->lockForUpdate()->first();
                $this->require($session && in_array($session->status, ['Planned', 'Active'], true), 'session_id', 'Select a Planned or Active session.');
                $ids = array_map('intval', $data['class_offering_ids']);
                sort($ids);
                $offerings = ClassOffering::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
                $this->require($offerings->count() === count($ids) && $offerings->every(fn ($o) => $o->session_id === $session->id && $o->status === 'Active' && $o->schoolClass()->where('is_active', true)->exists()), 'class_offering_ids', 'Select active classes offered in this session.');
                $type = ExamType::whereKey($data['exam_type_id'])->lockForUpdate()->first();
                $this->require($type && $type->is_active, 'exam_type_id', 'Select an active examination type.');
                $policy = GradingPolicy::whereKey($data['grading_policy_id'])->lockForUpdate()->first();
                $this->require($policy && $policy->status === 'Active' && $policy->approved_by !== null && $policy->approved_at !== null, 'grading_policy_id', 'An explicitly approved Active grading policy is required.');
                $name = \Normalizer::normalize(trim($data['name']), \Normalizer::FORM_C);
                $normalized = mb_strtolower(preg_replace('/\s+/u', ' ', $name));
                $this->require($name !== '' && mb_strlen($normalized) <= 150 && mb_strlen($name) <= 150, 'name', 'Enter a valid examination name.');
                $sequence = IdentifierSequence::where('kind', 'Examination')->where('scope_key', 'global')->lockForUpdate()->first();
                if (! $sequence) {
                    $this->require(! Examination::exists(), 'examination', 'Existing examinations require approved sequence reconciliation.');
                    $sequence = IdentifierSequence::forceCreate(['kind' => 'Examination', 'scope_key' => 'global', 'next_number' => 1]);
                }
                $number = $sequence->next_number;
                $this->require($number >= 1 && $number <= 999999, 'examination', 'Examination code sequence exhausted.');
                $code = 'EXM'.str_pad((string) $number, 6, '0', STR_PAD_LEFT);
                $this->require(! Examination::where('code', '>=', $code)->exists(), 'examination', 'Sequence reconciliation required; code allocation refused.');
                $exam = Examination::forceCreate(['session_id' => $session->id, 'exam_type_id' => $type->id, 'code' => $code, 'name' => $name, 'name_normalized' => $normalized, 'starts_on' => $data['starts_on'], 'ends_on' => $data['ends_on'], 'symbol_bs_year' => $data['symbol_bs_year'], 'status' => 'Draft', 'revision' => 1]);
                foreach ($offerings as $offering) {
                    ExamClass::forceCreate(['exam_id' => $exam->id, 'session_id' => $session->id, 'class_offering_id' => $offering->id, 'grading_policy_id' => $policy->id]);
                }
                $sequence->next_number = $number + 1;
                $sequence->save();
                AuditEvent::forceCreate(['actor_id' => $actor->id, 'actor_kind' => 'Staff', 'action' => 'exam.created', 'entity_type' => 'Examination', 'entity_id' => $exam->id, 'correlation_id' => (string) Str::uuid(), 'before_data' => null, 'after_data' => ['code' => $code, 'session_id' => $session->id, 'class_offering_ids' => $ids, 'grading_policy_id' => $policy->id, 'status' => 'Draft', 'symbol_bs_year' => $exam->symbol_bs_year], 'occurred_at' => now()]);

                return $exam;
            }, 3);
        } catch (QueryException $e) {
            if (($e->errorInfo[1] ?? null) === 1062) {
                throw ValidationException::withMessages(['name' => 'Duplicate examination name or identifier; refresh and retry.']);
            }
            throw $e;
        }
    }

    private function require(bool $valid, string $field, string $message): void
    {
        if (! $valid) {
            throw ValidationException::withMessages([$field => $message]);
        }
    }
}
