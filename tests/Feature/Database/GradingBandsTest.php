<?php

namespace Tests\Feature\Database;

use App\Services\Results\ExactArithmetic;
use App\Services\Results\GradingRegistry;
use App\Services\Results\ResultCalculator;
use Tests\Support\AcademicDatabaseTestCase;

class GradingBandsTest extends AcademicDatabaseTestCase
{
    public function test_registry_preserves_all_approved_boundaries_precision_and_ng(): void
    {
        $bands = GradingRegistry::resolve(GradingRegistry::VERSION)['bands'];
        $this->assertCount(8, $bands);
        $this->assertSame(range(1, 8), array_column($bands, 'id'));
        $this->assertSame(['NG', 'D', 'C', 'C+', 'B', 'B+', 'A', 'A+'], array_column($bands, 'grade_code'));
        $this->assertSame([null, '1.60', '2.00', '2.40', '2.80', '3.20', '3.60', '4.00'], array_column($bands, 'grade_point'));
        $this->assertSame(['0.00', '35.00', '40.00', '50.00', '60.00', '70.00', '80.00', '90.00'], array_column($bands, 'lower_percent'));
        $this->assertSame('100.00', end($bands)['upper_percent']);
        foreach ($bands as $i => $band) {
            $this->assertSame($i === 0, $band['is_ng']);
            $this->assertSame($i === 7, $band['upper_inclusive']);
            if ($i > 0) {
                $this->assertSame($bands[$i - 1]['upper_percent'], $band['lower_percent']);
            }
        }
    }

    public function test_registry_is_immutable_and_cannot_be_extended_by_request_data(): void
    {
        $policy = GradingRegistry::resolve(GradingRegistry::VERSION);
        $forged = $policy;
        $forged['bands'][0]['grade_point'] = '4.00';
        $forged['bands'][1]['upper_percent'] = '100.00';
        $forged['bands'][] = ['grade_code' => 'NEW'];
        $this->assertNotSame($forged, GradingRegistry::resolve(GradingRegistry::VERSION));
        $this->assertSame($policy, GradingRegistry::resolve(GradingRegistry::VERSION));
        $this->assertStringContainsString('D06', GradingRegistry::APPROVAL);
    }

    public function test_display_rounding_does_not_award_a_higher_band(): void
    {
        $calculator = new ResultCalculator;
        $config = ['code_snapshot' => 'TEST', 'name_snapshot' => 'Synthetic', 'credit_hours' => '3.00', 'theory_max' => '300.00', 'theory_pass' => '0.00', 'practical_max' => null, 'practical_pass' => null];
        $subject = fn ($score) => $calculator->subject(['subject_id' => 1, 'configuration' => $config,
            'marks' => ['theory_mark' => $score, 'theory_absent' => false, 'practical_mark' => null, 'practical_absent' => false]], GradingRegistry::resolve(GradingRegistry::VERSION)['bands']);
        $this->assertSame('A', $subject('269.99')['grade_code']);
        $this->assertSame('A+', $subject('270.00')['grade_code']);
        $this->assertSame('A+', $subject('300.00')['grade_code']);
        $this->assertSame('90.00', ExactArithmetic::display('2699900', '300'));
    }
}
