<?php

namespace Tests\Feature;

use App\Services\Results\GradingRegistry;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\ExaminationDatabaseTestCase;

class InitialGradingPolicyTest extends ExaminationDatabaseTestCase
{
    public function test_approved_grades_are_fixed_and_the_old_provisioning_endpoint_is_absent(): void
    {
        $registry = GradingRegistry::resolve(GradingRegistry::VERSION);
        $this->assertSame('HALF_UP', $registry['rounding_mode']);
        $this->assertSame(2, $registry['display_places']);
        $this->assertSame(['NG', 'D', 'C', 'C+', 'B', 'B+', 'A', 'A+'], array_column($registry['bands'], 'grade_code'));
        $this->assertSame([null, '1.60', '2.00', '2.40', '2.80', '3.20', '3.60', '4.00'], array_column($registry['bands'], 'grade_point'));
        $this->assertSame(['0.00', '35.00', '40.00', '50.00', '60.00', '70.00', '80.00', '90.00'], array_column($registry['bands'], 'lower_percent'));
        $this->assertSame(['35.00', '40.00', '50.00', '60.00', '70.00', '80.00', '90.00', '100.00'], array_column($registry['bands'], 'upper_percent'));
        $this->assertSame([false, false, false, false, false, false, false, true], array_column($registry['bands'], 'upper_inclusive'));
        $this->assertSame([true, false, false, false, false, false, false, false], array_column($registry['bands'], 'is_ng'));
        $this->postJson('/admin/grading-policies/initial', ['confirmed' => 1, 'bands' => []])->assertNotFound();
        $this->expectException(HttpException::class);
        GradingRegistry::resolve('forged');
    }
}
