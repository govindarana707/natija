<?php

namespace App\Services\Academic;

use App\Models\AuditEvent;
use App\Models\ClassOffering;
use App\Models\ClassProgressionRule;
use App\Models\ExamClass;
use App\Models\ProgressionPolicy;
use App\Models\SchoolClass;
use App\Models\YearEndPlan;
use App\Models\YearEndPlanExam;
use App\Services\Examinations\ExaminationMutation;
use Illuminate\Support\Facades\DB;

class LifecycleConfiguration
{
    public function approve(int $actorId, int $version, array $data): void
    {
        DB::transaction(function () use ($actorId, $version, $data): void {
            $actor = SessionWriteGuard::actor($actorId, $version);
            $offering = ClassOffering::whereKey($data['offering_id'])->lockForUpdate()->firstOrFail();
            abort_unless(in_array($offering->session->status, ['Planned', 'Active'], true) && $offering->status === 'Active', 409, 'Historical/inactive offering cannot be configured.');
            abort_unless($offering->lifecycle_configuration_revision === (int) $data['expected_revision'], 409, 'Configuration changed.');
            abort_if(AuditEvent::where('action', 'enrollment.lifecycle_applied')->whereJsonContains('after_data->source_offering_ids', $offering->id)->exists(), 409, 'A historical lifecycle decision already references this configuration.');
            $now = now('UTC');
            if ($data['kind'] === 'progression') {
                $rules = collect($data['rules'])->keyBy('class_id');
                abort_unless($rules->count() === count($data['rules']) && $rules->has($offering->class_id), 422, 'One explicit rule per class, including this offering, is required.');
                abort_unless(SchoolClass::whereIn('id', $rules->keys())->where('is_active', 1)->count() === $rules->count(), 422, 'Use eligible classes.');
                $seen = [];
                $visiting = [];
                $ordered = [];
                $visit = function ($id) use (&$visit, &$seen, &$visiting, &$ordered, $rules): void {
                    abort_if(isset($visiting[$id]), 422, 'Progression cycles are prohibited.');
                    if (isset($seen[$id])) {
                        return;
                    }
                    $rule = $rules->get($id);
                    abort_unless($rule, 422, 'Every successor requires an explicit rule.');
                    $final = filter_var($rule['is_final_class'], FILTER_VALIDATE_BOOLEAN);
                    $next = $rule['next_class_id'] ?? null;
                    abort_unless($final ? $next === null : ($next !== null && (int) $next !== (int) $id), 422, 'Declare final class or a different successor, never both.');
                    $visiting[$id] = true;
                    if ($next !== null) {
                        $visit((int) $next);
                    }
                    unset($visiting[$id]);
                    $seen[$id] = true;
                    $ordered[] = $rule;
                };
                foreach ($rules->keys() as $id) {
                    $visit($id);
                }
                $policy = ProgressionPolicy::forceCreate(['created_at' => $now]);
                foreach ($ordered as $rule) {
                    ClassProgressionRule::forceCreate(['progression_policy_id' => $policy->id, 'class_id' => $rule['class_id'], 'next_class_id' => $rule['next_class_id'] ?? null, 'is_final_class' => $rule['is_final_class']]);
                }
                $policy->forceFill(['approved_by' => $actor->id, 'approved_at' => $now])->save();
                $offering->progression_policy_id = $policy->id;
            } else {
                $ids = $data['exam_class_ids'];
                abort_unless(count(array_unique($ids)) === count($ids) && in_array((int) $data['final_exam_class_id'], array_map('intval', $ids), true), 422, 'One final must belong to the explicit required set.');
                abort_unless(ExamClass::whereIn('id', $ids)->where('class_offering_id', $offering->id)->where('session_id', $offering->session_id)->lockForUpdate()->count() === count($ids), 422, 'Required examinations must match the offering.');
                $plan = YearEndPlan::forceCreate(['class_offering_id' => $offering->id, 'created_at' => $now]);
                foreach ($ids as $id) {
                    YearEndPlanExam::forceCreate(['year_end_plan_id' => $plan->id, 'class_offering_id' => $offering->id, 'exam_class_id' => $id, 'is_final' => (int) $id === (int) $data['final_exam_class_id']]);
                }
                $plan->forceFill(['approved_by' => $actor->id, 'approved_at' => $now])->save();
                $offering->year_end_plan_id = $plan->id;
            }
            $offering->lifecycle_configuration_revision++;
            $offering->save();
            app(ExaminationMutation::class)->audit($actor, 'academic.lifecycle_configuration_approved', 'ClassOffering', $offering->id, $offering->only(['progression_policy_id', 'year_end_plan_id', 'lifecycle_configuration_revision']) + ['reason' => $data['reason']]);
        }, 3);
    }
}
