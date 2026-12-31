<?php

namespace Tests\Feature\Database;

use App\Models\ExamClass;
use App\Services\Results\GradingRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\Support\ExaminationDatabaseTestCase;

class GradingPolicyFoundationTest extends ExaminationDatabaseTestCase
{
    public function test_approved_version_is_fixed_resolvable_and_cannot_be_forged_during_configuration(): void
    {
        $this->assertFalse(Schema::hasTable('grading_policies'));
        $this->assertFalse(Schema::hasTable('grading_bands'));
        $f = $this->rosterFixture();
        $model = ExamClass::findOrFail($f['class']);
        $this->assertSame(GradingRegistry::VERSION, $model->grading_version);
        $policy = GradingRegistry::resolve($model->grading_version);
        $this->assertSame(1, $policy['version']);
        $this->assertSame('HALF_UP', $policy['rounding_mode']);
        $this->assertSame(2, $policy['display_places']);
        $this->assertSame(GradingRegistry::CONTRACT, $policy['policy_contract']);
        $this->assertTrue($model->isFillable('grading_version'));
        $this->assertFalse($model->isFillable('processed_by'));
        $this->assertFalse($model->isFillable('result_generation'));
        $this->rejected(fn () => DB::table('exam_classes')->update(['grading_version' => 'owner-unknown']), 3819, 'ck_class_grading');
        $this->populatedRollbackRefused();
        $this->assertSame($model->grading_version, $model->fresh()->grading_version);
    }

    public function test_unrecognized_contract_fails_closed_without_policy_writes(): void
    {
        foreach (['', 'policy-lookup', 'V1', GradingRegistry::VERSION.' '] as $invalid) {
            try {
                GradingRegistry::resolve($invalid);
                $this->fail('Unknown policy accepted');
            } catch (HttpExceptionInterface $e) {
                $this->assertSame(409, $e->getStatusCode());
            }
        }
        $this->assertSame(GradingRegistry::NAME, GradingRegistry::resolve(GradingRegistry::VERSION)['name']);
        $this->assertDatabaseCount('exam_classes', 0);
        $this->assertDatabaseCount('audit_events', 0);
    }
}
