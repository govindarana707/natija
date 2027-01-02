<?php

namespace Tests\Feature;

use App\Models\Examination;
use App\Models\ExamSubject;
use App\Services\Marks\SubjectExaminationTiming;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\PublishedResultTestCase;

class OptionalSubjectScheduleTest extends PublishedResultTestCase
{
    public static function schedules(): array
    {
        return [['complete', 2], ['partial', 1], ['absent', 0]];
    }

    #[DataProvider('schedules')]
    public function test_results_can_be_published_with_any_schedule_coverage(string $coverage, int $count): void
    {
        $this->subjectScheduleCount = $count;
        $class = $this->verifiedRun();
        $this->assertSame($count, DB::table('exam_subjects')->where('exam_class_id', $class->id)->whereNotNull('starts_at')->count());
        $this->post('/admin/results/publication', $this->publicationPayload($class))->assertRedirect();
        $this->assertSame('Published', $class->fresh()->result_state);
        $result = $class->studentResults()->firstOrFail();
        $this->get('/admin/marksheets/'.$result->id.'/pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_timing_uses_nepal_end_of_day_only_for_unscheduled_subjects(): void
    {
        $exam = (new Examination)->forceFill(['ends_on' => '2026-07-15']);
        $subject = new ExamSubject;
        $this->assertTrue(SubjectExaminationTiming::endAt($exam, $subject)->equalTo(CarbonImmutable::parse('2026-07-15 18:15:00', 'UTC')));
        $subject->forceFill(['starts_at' => '2026-07-15 04:15:00', 'ends_at' => '2026-07-15 05:15:00']);
        $this->assertTrue(SubjectExaminationTiming::endAt($exam, $subject)->equalTo(CarbonImmutable::parse('2026-07-15 05:15:00', 'UTC')));
        $subject->forceFill(['ends_at' => null]);
        $this->assertNull(SubjectExaminationTiming::endAt($exam, $subject));
    }
}
