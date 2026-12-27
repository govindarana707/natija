<?php

namespace App\Services\Examinations;

use App\Models\Examination;
use App\Models\GradingBand;
use App\Models\GradingPolicy;
use App\Models\SchoolProfile;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ProvisionInitialGradingPolicy
{
    public const NAME = 'NATIJA Initial D06';

    public const BANDS = [['0.00', '35.00', 'NG', null], ['35.00', '40.00', 'D', '1.60'], ['40.00', '50.00', 'C', '2.00'], ['50.00', '60.00', 'C+', '2.40'], ['60.00', '70.00', 'B', '2.80'], ['70.00', '80.00', 'B+', '3.20'], ['80.00', '90.00', 'A', '3.60'], ['90.00', '100.00', 'A+', '4.00']];

    public const CONTRACT = ['version' => 'D06-A04-v1', 'ng_precedence' => 'component_failure_or_absence_or_ng_band', 'selected_optionals' => 'all_applicable_must_pass', 'absence_aggregate' => 'zero_with_explicit_absence', 'percentage' => 'applicable_maxima_only', 'gpa' => 'credit_weighted_exact', 'classification' => 'exact_before_display_rounding', 'rounding' => 'HALF_UP', 'display_places' => 2, 'regulatory_certification' => false];

    public function provision(int $actorId, int $version, string $reason): GradingPolicy
    {
        return DB::transaction(function () use ($actorId, $version, $reason): GradingPolicy {
            abort_unless(SchoolProfile::whereKey(1)->lockForUpdate()->first(), 409);
            $actor = User::whereKey($actorId)->lockForUpdate()->first();
            abort_unless($actor && $actor->auth_version === $version, 403);
            Gate::forUser($actor)->authorize('provisionGradingPolicy', Examination::class);
            $existing = GradingPolicy::where('name', self::NAME)->where('version', 1)->lockForUpdate()->first();
            if ($existing) {
                abort_unless($this->validInitial($existing), 409, 'Existing initial policy differs from the approved contract; no data was overwritten.');

                return $existing;
            }
            $policy = GradingPolicy::forceCreate(['name' => self::NAME, 'version' => 1, 'status' => 'Draft', 'rounding_mode' => 'HALF_UP', 'display_places' => 2, 'policy_contract' => self::CONTRACT]);
            foreach (self::BANDS as [$lower,$upper,$grade,$point]) {
                GradingBand::forceCreate(['grading_policy_id' => $policy->id, 'lower_percent' => $lower, 'upper_percent' => $upper, 'upper_inclusive' => $upper === '100.00', 'grade_code' => $grade, 'grade_point' => $point, 'is_ng' => $grade === 'NG']);
            }
            $policy->forceFill(['status' => 'Active', 'approved_by' => $actor->id, 'approved_at' => now()])->save();
            app(ExaminationMutation::class)->audit($actor, 'grading.initial_provisioned', 'GradingPolicy', $policy->id, ['version' => 1, 'contract' => self::CONTRACT['version'], 'reason' => $reason]);

            return $policy;
        }, 3);
    }

    public function validInitial(GradingPolicy $policy): bool
    {
        if ($policy->policy_contract != self::CONTRACT || $policy->status !== 'Active' || ! $policy->approved_by || ! $policy->approved_at || $policy->rounding_mode !== 'HALF_UP' || $policy->display_places !== 2) {
            return false;
        }
        $bands = $policy->bands()->orderBy('lower_percent')->get();
        if ($bands->count() !== 8) {
            return false;
        }
        foreach (self::BANDS as $i => [$lower,$upper,$grade,$point]) {
            $band = $bands[$i];
            if ($band->lower_percent !== $lower || $band->upper_percent !== $upper || $band->grade_code !== $grade || $band->grade_point !== $point || $band->upper_inclusive !== ($upper === '100.00') || $band->is_ng !== ($grade === 'NG')) {
                return false;
            }
        }

        return true;
    }
}
