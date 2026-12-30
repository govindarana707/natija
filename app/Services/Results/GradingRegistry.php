<?php

namespace App\Services\Results;

// Owner-approved DS01.5 grading amendment. Values copied from the D06/A04
// initial policy convention. Band IDs are stable contract ordinals, never row IDs.
final class GradingRegistry
{
    public const NAME = 'NATIJA Initial D06';

    public const BANDS = [['0.00', '35.00', 'NG', null], ['35.00', '40.00', 'D', '1.60'], ['40.00', '50.00', 'C', '2.00'], ['50.00', '60.00', 'C+', '2.40'], ['60.00', '70.00', 'B', '2.80'], ['70.00', '80.00', 'B+', '3.20'], ['80.00', '90.00', 'A', '3.60'], ['90.00', '100.00', 'A+', '4.00']];

    public const CONTRACT = ['version' => 'D06-A04-v1', 'ng_precedence' => 'component_failure_or_absence_or_ng_band', 'selected_optionals' => 'all_applicable_must_pass', 'absence_aggregate' => 'zero_with_explicit_absence', 'percentage' => 'applicable_maxima_only', 'gpa' => 'credit_weighted_exact', 'classification' => 'exact_before_display_rounding', 'rounding' => 'HALF_UP', 'display_places' => 2, 'regulatory_certification' => false];

    // Approval provenance survives retirement of the initial policy and its numeric band identifiers.
    public const APPROVAL = 'DS01.5 grading amendment / D06-A04 initial policy v1';

    public const VERSION = self::CONTRACT['version'];

    public static function resolve(string $version): array
    {
        abort_unless($version === self::VERSION, 409, 'Unsupported grading version.');
        $bands = [];
        foreach (self::BANDS as $i => [$lower,$upper,$code,$point]) {
            $bands[] = ['id' => $i + 1, 'lower_percent' => $lower, 'upper_percent' => $upper, 'upper_inclusive' => $upper === '100.00',
                'grade_code' => $code, 'grade_point' => $point, 'is_ng' => $code === 'NG'];
        }

        return ['id' => 1, 'name' => self::NAME, 'version' => 1, 'rounding_mode' => 'HALF_UP', 'display_places' => 2, 'policy_contract' => self::CONTRACT, 'bands' => $bands];
    }
}
