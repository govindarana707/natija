<?php

namespace Tests\Unit;

use App\Services\Examinations\ProvisionInitialGradingPolicy;
use App\Services\Results\ExactArithmetic;
use App\Services\Results\MeritRanking;
use App\Services\Results\ResultCalculator;
use Tests\TestCase;

class ExactResultsTest extends TestCase
{
    private function bands(): array
    {
        $out = [];
        foreach (ProvisionInitialGradingPolicy::BANDS as $i => [$lower,$upper,$code,$point]) {
            $out[] = ['id' => $i + 1, 'lower_percent' => $lower, 'upper_percent' => $upper, 'upper_inclusive' => $upper === '100.00', 'grade_code' => $code, 'grade_point' => $point, 'is_ng' => $code === 'NG'];
        }

return $out;
    }

    private function input(mixed $theory = '100.00', array $config = [], array $marks = []): array
    {
        return ['subject_id' => 1, 'configuration' => array_replace(['code_snapshot' => 'MATH', 'name_snapshot' => 'Mathematics', 'theory_max' => '100.00', 'theory_pass' => '0.00', 'practical_max' => null, 'practical_pass' => null, 'credit_hours' => '4.00'], $config), 'marks' => array_replace(['theory_mark' => $theory, 'practical_mark' => null, 'theory_absent' => false, 'practical_absent' => false], $marks)];
    }

    public function test_all_approved_grade_boundaries_are_classified_before_rounding(): void
    {
        $calculator = new ResultCalculator;
        foreach ([['0.00', 'NG', null], ['34.99', 'NG', null], ['35.00', 'D', '1.60'], ['39.99', 'D', '1.60'], ['40.00', 'C', '2.00'], ['49.99', 'C', '2.00'], ['50.00', 'C+', '2.40'], ['59.99', 'C+', '2.40'], ['60.00', 'B', '2.80'], ['69.99', 'B', '2.80'], ['70.00', 'B+', '3.20'], ['79.99', 'B+', '3.20'], ['80.00', 'A', '3.60'], ['89.99', 'A', '3.60'], ['90.00', 'A+', '4.00'], ['100.00', 'A+', '4.00']] as [$mark,$code,$point]) {
            $result = $calculator->subject($this->input($mark), $this->bands());
            $this->assertSame($code, $result['grade_code'], $mark);
            $this->assertSame($point, $result['grade_point'], $mark);
        }
        $near = $calculator->calculate([$this->input('69.99', ['theory_max' => '200.00'])], $this->bands());
        $this->assertSame('35.00', $near['percentage_display']);
        $this->assertSame('NG', $near['result_status']);
        $this->assertNull($near['gpa_display']);
    }

    public function test_zero_missing_absence_optional_failure_and_component_ng_are_distinct(): void
    {
        $c = new ResultCalculator;
        $bands = $this->bands();
        $zero = $c->calculate([$this->input('0.00')], $bands);
        $this->assertSame('NG', $zero['result_status']);
        $this->assertSame('0.00', $zero['obtained_total']);
        $this->assertTrue($zero['subjects'][0]['component_passed']);
        $missing = $c->calculate([$this->input(null)], $bands);
        $this->assertSame('Incomplete', $missing['result_status']);
        $this->assertNull($missing['obtained_total']);
        $absent = $c->calculate([$this->input(null, [], ['theory_absent' => true])], $bands);
        $this->assertSame('NG', $absent['result_status']);
        $this->assertSame('0.00', $absent['obtained_total']);
        $this->assertFalse($absent['subjects'][0]['component_passed']);
        $failed = $c->subject($this->input('34.00', ['theory_pass' => '35.00', 'practical_max' => '100.00', 'practical_pass' => '35.00'], ['practical_mark' => '100.00']), $bands);
        $this->assertSame('NG', $failed['grade_code']);
        $this->assertSame(5, $failed['threshold_band_id']);
        $this->assertNull($failed['grade_point']);
        $optional = $this->input('34.00', ['requirement_kind' => 'Optional']);
        $all = $c->calculate([$this->input('100.00'), $optional], $bands);
        $this->assertSame('NG', $all['result_status']);
        $this->assertSame('67.00', $all['percentage_display']);
        $this->assertNull($all['gpa_display']);
        foreach ([$this->input('100.01'), $this->input('1.001'), $this->input('1e2'), $this->input('1.00', [], ['theory_absent' => true]), $this->input('100.00', [], ['practical_mark' => '0.00'])] as $bad) {
            $this->assertSame('Invalid', $c->calculate([$bad], $bands)['result_status']);
        }
    }

    public function test_weighted_gpa_and_display_half_up_use_exact_integer_ratios(): void
    {
        $a = $this->input('95.00', ['credit_hours' => '1.01']);
        $b = $this->input('45.00', ['credit_hours' => '2.99']);
        $b['subject_id'] = 2;
        $result = (new ResultCalculator)->calculate([$a, $b], $this->bands());
        $this->assertSame('140.00', $result['obtained_total']);
        $this->assertSame('200.00', $result['applicable_max_total']);
        $this->assertSame('70.00', $result['percentage_display']);
        $this->assertSame('10.0200', $result['weighted_grade_sum']);
        $this->assertSame('4.00', $result['credit_sum']);
        $this->assertSame('2.51', $result['gpa_display']);
        $this->assertSame('0.01', ExactArithmetic::display('1', '2'));
        $this->assertSame('0.00', ExactArithmetic::display('49', '100'));
    }

    public function test_explicit_merge_sort_empty_reverse_and_stable_ties(): void
    {
        $sort = new MeritRanking;
        foreach ([[[], []], [[1], [1]], [[5, 4, 3, 2, 1], [1, 2, 3, 4, 5]], [[2, 1, 2, 1], [1, 1, 2, 2]]] as [$input,$expected]) {
            $this->assertSame($expected, $sort->mergeSort($input, fn ($a, $b) => $a <=> $b));
        }
        $this->assertSame([['score' => 1, 'id' => 'a'], ['score' => 1, 'id' => 'b']], $sort->mergeSort([['score' => 1, 'id' => 'a'], ['score' => 1, 'id' => 'b']], fn ($a, $b) => $a['score'] <=> $b['score']));
    }

    public function test_comparable_cohorts_shared_competition_ranks_and_exact_tie_breaks(): void
    {
        $row = fn ($code, $obtained, $gpa, $descriptor = ['subjects' => [1]], $status = 'Pass') => ['student_code' => $code, 'result_status' => $status, 'comparability_snapshot' => $descriptor, 'exact' => ['obtained' => $obtained, 'maximum' => '10000', 'weighted' => $gpa, 'credits' => '100']];
        $rows = (new MeritRanking)->rank([$row('ST000003', '8000', '32000'), $row('ST000002', '9000', '36000'), $row('ST000001', '9000', '36000'), $row('ST000004', '7000', '28000'), $row('ST000005', '9900', '40000', ['subjects' => [1]], 'NG'), $row('ST000006', '7000', '28000', ['subjects' => [2]])]);
        $this->assertSame([3, 1, 1, 4, null, 1], array_column($rows, 'rank_number'));
        $gpa = (new MeritRanking)->rank([$row('ST000001', '7000', '25050'), $row('ST000002', '7000', '25051')]);
        $this->assertSame([2, 1], array_column($gpa, 'rank_number'));
        $large = $row('ST000001', '99999999999998', '40000');
        $large['exact']['maximum'] = '99999999999999';
        $other = $large;
        $other['student_code'] = 'ST000002';
        $other['exact']['obtained'] = '99999999999997';
        $this->assertSame([1, 2], array_column((new MeritRanking)->rank([$large, $other]), 'rank_number'));
    }

    public function test_comparability_canonicalization_ignores_marks_and_section_but_separates_configuration(): void
    {
        $c = new ResultCalculator;
        $policy = ['name' => 'D06', 'version' => 1, 'rounding_mode' => 'HALF_UP', 'display_places' => 2, 'policy_contract' => ProvisionInitialGradingPolicy::CONTRACT, 'bands' => $this->bands()];
        $a = $this->input('95.00');
        $b = $this->input('45.00');
        $b['section'] = 'B';
        $this->assertSame(ExactArithmetic::canonical($c->descriptor([$a], $policy)), ExactArithmetic::canonical($c->descriptor([$b],$policy)));
        $b['configuration']['credit_hours'] = '2.00';
        $this->assertNotSame(ExactArithmetic::canonical($c->descriptor([$a],$policy)),ExactArithmetic::canonical($c->descriptor([$b],$policy)));
        $this->assertSame('{"a":1,"b":2}',ExactArithmetic::canonical(['b' => 2, 'a' => 1]));
    }
}
