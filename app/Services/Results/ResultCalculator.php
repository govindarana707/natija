<?php

namespace App\Services\Results;

use App\Support\MarksDecimal;
use Illuminate\Validation\ValidationException;

class ResultCalculator
{
    public const VERSION = 'D06-A04-A06-v1';

    public function subject(array $input, array $bands): array
    {
        ExactArithmetic::available();
        $missing = false;
        $passed = true;
        $absent = false;
        $obtained = '0';
        $maximum = '0';
        try {
            $config = MarksDecimal::configurationValues($input['configuration']);
            foreach (['theory', 'practical'] as $part) {
                $flag = $input['marks'][$part.'_absent'] ?? false;
                if (! in_array($flag, [true, false, 0, 1, '0', '1'], true)) {
                    throw new \InvalidArgumentException('Invalid absence flag.');
                }
                $flag = (bool) $flag;
                $mark = MarksDecimal::cents($input['marks'][$part.'_mark'] ?? null);
                $max = $config[$part]['max'];
                if (($flag && $mark !== null) || ($max === null && ($mark !== null || $flag)) || ($mark !== null && $mark > $max)) {
                    throw new \InvalidArgumentException('Invalid component input.');
                }
                if ($max === null) {
                    continue;
                }
                $maximum = bcadd($maximum, (string) $max, 0);
                if ($mark === null && ! $flag) {
                    $missing = true;
                }
                if ($flag) {
                    $absent = true;
                    $passed = false;
                } elseif ($mark !== null && $mark < $config[$part]['pass']) {
                    $passed = false;
                }
                $obtained = bcadd($obtained, (string) ($mark ?? 0), 0);
            }
            if ($missing) {
                return ['result_status' => 'Incomplete', 'subject_obtained' => null, 'subject_max' => ExactArithmetic::scaled($maximum, 2), 'component_passed' => false, 'threshold_band_id' => null, 'grade_code' => null, 'grade_point' => null, 'failure_reason' => 'Required component missing.'];
            }
            $band = null;
            $numerator = bcmul($obtained, '10000', 0);
            foreach ($bands as $candidate) {
                $lower = (string) MarksDecimal::cents($candidate['lower_percent']);
                $upper = (string) MarksDecimal::cents($candidate['upper_percent']);
                $low = bccomp($numerator, bcmul($maximum, $lower, 0), 0);
                $high = bccomp($numerator, bcmul($maximum, $upper, 0), 0);
                if ($low >= 0 && ($high < 0 || ($high === 0 && $candidate['upper_inclusive']))) {
                    if ($band !== null) {
                        throw new \InvalidArgumentException('Overlapping grade bands.');
                    }$band = $candidate;
                }
            }
            if (! $band) {
                throw new \InvalidArgumentException('No applicable grade band.');
            }
            $ng = ! $passed || (bool) $band['is_ng'];

            return ['result_status' => $ng ? 'NG' : 'Pass', 'subject_obtained' => ExactArithmetic::scaled($obtained, 2), 'subject_max' => ExactArithmetic::scaled($maximum, 2), 'component_passed' => $passed, 'threshold_band_id' => $band['id'], 'grade_code' => $ng ? 'NG' : $band['grade_code'], 'grade_point' => $ng ? null : $band['grade_point'], 'failure_reason' => $ng ? ($absent ? 'Required component absent.' : (! $passed ? 'Required component below pass mark.' : 'NG percentage band.')) : null];
        } catch (ValidationException|\InvalidArgumentException $e) {
            return ['result_status' => 'Invalid', 'subject_obtained' => null, 'subject_max' => null, 'component_passed' => false, 'threshold_band_id' => null, 'grade_code' => null, 'grade_point' => null, 'failure_reason' => 'Invalid marks or grading configuration.'];
        }
    }

    public function calculate(array $subjects, array $bands): array
    {
        ExactArithmetic::available();
        $results = [];
        $total = '0';
        $maximum = '0';
        $weighted = '0';
        $credits = '0';
        $ng = false;
        $incomplete = false;
        $invalid = $subjects === [];
        foreach ($subjects as $key => $input) {
            $result = $this->subject($input, $bands);
            $results[$key] = $result;
            if ($result['result_status'] === 'Invalid') {
                $invalid = true;

                continue;
            }
            if ($result['result_status'] === 'Incomplete') {
                $incomplete = true;

                continue;
            }
            $credit = MarksDecimal::cents($input['configuration']['credit_hours']);
            if ($credit === null || $credit <= 0) {
                $invalid = true;

                continue;
            }
            $total = bcadd($total, (string) MarksDecimal::cents($result['subject_obtained']), 0);
            $maximum = bcadd($maximum, (string) MarksDecimal::cents($result['subject_max']), 0);
            $credits = bcadd($credits, (string) $credit, 0);
            if ($result['result_status'] === 'NG') {
                $ng = true;
            } else {
                $weighted = bcadd($weighted, bcmul((string) MarksDecimal::cents($result['grade_point']), (string) $credit, 0), 0);
            }
        }
        if ($invalid || $incomplete) {
            return ['result_status' => $invalid ? 'Invalid' : 'Incomplete', 'subjects' => $results, 'applicable_max_total' => null, 'obtained_total' => null, 'percentage_display' => null, 'weighted_grade_sum' => null, 'credit_sum' => null, 'gpa_display' => null, 'exact' => null];
        }

        return ['result_status' => $ng ? 'NG' : 'Pass', 'subjects' => $results, 'applicable_max_total' => ExactArithmetic::scaled($maximum, 2), 'obtained_total' => ExactArithmetic::scaled($total, 2), 'percentage_display' => ExactArithmetic::display(bcmul($total, '10000', 0), $maximum), 'weighted_grade_sum' => $ng ? null : ExactArithmetic::scaled($weighted, 4), 'credit_sum' => ExactArithmetic::scaled($credits, 2), 'gpa_display' => $ng ? null : ExactArithmetic::display($weighted, $credits), 'exact' => ['obtained' => $total, 'maximum' => $maximum, 'weighted' => $ng ? null : $weighted, 'credits' => $credits]];
    }

    public function descriptor(array $subjects, array $policy): array
    {
        $ordered = (new MeritRanking)->mergeSort(array_values($subjects), fn ($a, $b) => bccomp((string) $a['subject_id'], (string) $b['subject_id'], 0));
        $academic = [];
        foreach ($ordered as $subject) {
            $academic[] = ['subject_id' => $subject['subject_id'], 'code' => $subject['configuration']['code_snapshot'], 'components' => array_intersect_key($subject['configuration'], array_flip(['theory_max', 'theory_pass', 'practical_max', 'practical_pass', 'credit_hours']))];
        }
        $bands = [];
        foreach ($policy['bands'] as $band) {
            $bands[] = array_intersect_key($band, array_flip(['lower_percent', 'upper_percent', 'upper_inclusive', 'grade_code', 'grade_point', 'is_ng']));
        }

        return ['calculation_version' => self::VERSION, 'subjects' => $academic, 'policy' => array_intersect_key($policy, array_flip(['name', 'version', 'rounding_mode', 'display_places', 'policy_contract'])) + ['bands' => $bands]];
    }
}
