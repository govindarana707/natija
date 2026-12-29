<?php

namespace Tests\Feature;

use App\Models\Enrollment;
use App\Models\SchoolProfile;
use App\Models\User;
use App\Services\Results\ExactArithmetic;
use App\Services\Students\EnrollmentLifecycle;
use App\Services\Students\EnrollStudent;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Process\Process;
use Tests\Support\Ds04DatabaseTestCase;

class Ds05EnrollmentIntegrityTest extends Ds04DatabaseTestCase
{
    private User $admin;

    private array $data;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-07-01 00:00:00', 'UTC'));
        SchoolProfile::create(['name' => 'Synthetic School', 'address' => 'Test', 'phone' => '000', 'principal_name' => 'Test Principal']);
        $this->admin = User::findOrFail($this->actor());
        $this->admin->forceFill(['must_change_password' => false])->save();
        $session = $this->academicSession();
        DB::table('academic_sessions')->where('id', $session)->update(['status' => 'Active']);
        [$class, $section] = $this->scope($session);
        $this->data = ['session_id' => $session, 'class_id' => $class, 'section_label' => $section, 'roll_mode' => 'Automatic', 'starts_on' => '2026-04-15', 'change_reason' => 'Synthetic enrollment'];
    }

    private function enroll(string $code): Enrollment
    {
        return app(EnrollStudent::class)->apply($this->admin->id, 1, $this->student($code), $this->data);
    }

    public function test_sql_guards_retain_owner_scope_and_anchor_after_withdrawal(): void
    {
        $first = $this->enroll('ST000001');
        $second = $this->enroll('ST000002');
        DB::table('enrollments')->where('id', $first->id)->update(['status' => 'Withdrawn', 'ends_on' => '2026-07-01']);
        foreach (['roll_number' => '9', 'student_id' => $second->student_id, 'section_label' => 'A', 'roll_next_number' => null, 'allocated_by' => 999] as $field => $value) {
            $this->rejected(fn () => DB::table('enrollments')->where('id', $first->id)->update([$field => $value]), 1644, $field === 'roll_next_number' ? 'anchor' : 'immutable');
        }
        $this->rejected(fn () => DB::table('enrollments')->where('id', $first->id)->delete(), 1644, 'Permanent');
        $this->rejected(fn () => DB::table('enrollments')->where('id', $first->id)->update(['roll_next_number' => 2]), 1644, 'anchor');
        $this->rejected(fn () => DB::table('enrollments')->where('id', $second->id)->update(['roll_next_number' => 4]), 1644, 'anchor');
        $row = $this->enrollmentRow($first->session_id, $first->class_id, '', $first->student_id, $this->admin->id);
        $this->rejected(fn () => DB::table('enrollments')->insert($row), 1062, 'uq_enrollments_student_session');
        $row['student_id'] = $this->student('ST000003');
        $row['roll_number'] = '1';
        $this->rejected(fn () => DB::table('enrollments')->insert($row), 1062, 'uq_enrollments_roll_scope');
        $row['roll_number'] = '5';
        $row['roll_next_number'] = 6;
        $this->rejected(fn () => DB::table('enrollments')->insert($row), 1062, 'uq_enrollments_counter_anchor');
        $this->assertSame(2, Enrollment::count());
        $this->assertFalse(DB::getSchemaBuilder()->hasTable('roll_allocations'));
        $this->assertFalse(DB::getSchemaBuilder()->hasTable('enrollment_subject_choices'));
    }

    public function test_audit_failure_restores_existing_anchor_and_stale_actor_is_denied(): void
    {
        $first = $this->enroll('ST000001');
        $other = $this->student('ST000002');
        DB::unprepared("CREATE TRIGGER fail_ds05_audit BEFORE INSERT ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic allocation audit failure'");
        try {
            app(EnrollStudent::class)->apply($this->admin->id, 1, $other, $this->data);
            $this->fail('Audit failure must abort allocation.');
        } catch (QueryException $error) {
            $this->assertStringContainsString('Synthetic allocation audit failure', $error->getMessage());
        }
        DB::unprepared('DROP TRIGGER fail_ds05_audit');
        $this->assertSame(2, $first->fresh()->roll_next_number);
        $this->assertSame(1, Enrollment::count());
        $this->admin->forceFill(['auth_version' => 2])->save();
        try {
            app(EnrollStudent::class)->apply($this->admin->id, 1, $other, $this->data);
            $this->fail('Stale authentication must be denied.');
        } catch (HttpException $error) {
            $this->assertSame(403, $error->getStatusCode());
        }
        $this->assertSame(2, $first->fresh()->roll_next_number);
    }

    public function test_two_real_writers_wait_for_school_lock_then_allocate_one_anchor_and_distinct_rolls(): void
    {
        $students = [$this->student('ST000001'), $this->student('ST000002')];
        $script = tempnam(sys_get_temp_dir(), 'natija-ds05-');
        $code = '<?php require '.var_export(base_path('vendor/autoload.php'), true).'; $app=require '.var_export(base_path('bootstrap/app.php'), true).'; $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap(); $c=json_decode(getenv("NATIJA_RACE_DB"),true); if(!$app->environment("testing") || !preg_match("/^natija_academic_test_[a-f0-9]{16}$/D",$c["database"]) || !in_array($c["host"],["127.0.0.1","localhost","::1"],true)) exit(2); config(["database.connections.academic_testing"=>$c]); Illuminate\\Support\\Facades\\DB::setDefaultConnection("academic_testing"); echo "READY\n";flush(); $e=app(App\\Services\\Students\\EnrollStudent::class)->apply((int)getenv("NATIJA_ACTOR"),1,(int)getenv("NATIJA_STUDENT"),json_decode(getenv("NATIJA_INPUT"),true));echo "ROLL:".$e->roll_number;';
        file_put_contents($script, $code);
        $processes = [];
        DB::beginTransaction();
        DB::table('school_profile')->where('id', 1)->lockForUpdate()->first();
        try {
            foreach ($students as $student) {
                $process = new Process([PHP_BINARY, $script], base_path(), ['APP_ENV' => 'testing', 'NATIJA_RACE_DB' => json_encode(config('database.connections.academic_testing')), 'NATIJA_ACTOR' => (string) $this->admin->id, 'NATIJA_STUDENT' => (string) $student, 'NATIJA_INPUT' => json_encode($this->data)]);
                $process->setTimeout(30);
                $process->start();
                $processes[] = $process;
            }
            foreach ($processes as $process) {
                $this->assertTrue($process->waitUntil(fn ($type, $output) => str_contains($output, 'READY')));
                $this->assertTrue($process->isRunning());
                $this->assertStringNotContainsString('ROLL:', $process->getOutput());
            }
            DB::commit();
            foreach ($processes as $process) {
                $this->assertSame(0, $process->wait(), $process->getErrorOutput().$process->getOutput());
                $this->assertMatchesRegularExpression('/ROLL:[12]$/D', $process->getOutput());
            }
        } finally {
            if (DB::transactionLevel()) {
                DB::rollBack();
            }
            foreach ($processes as $process) {
                $process->stop();
            }
            unlink($script);
        }
        $this->assertSame(['1', '2'], Enrollment::orderBy('roll_number')->pluck('roll_number')->all());
        $this->assertSame(1, Enrollment::whereNotNull('roll_next_number')->count());
        $this->assertSame(3, Enrollment::whereNotNull('roll_next_number')->sole()->roll_next_number);
        $this->assertSame(2, DB::table('audit_events')->where('action', 'student.enrolled')->count());
    }

    public function test_next_session_repetition_keeps_roll_owner_and_retries_idempotently(): void
    {
        $entry = $this->enroll('ST000001');
        $target = DB::table('academic_sessions')->insertGetId(['label' => '2084', 'starts_on' => '2027-04-14', 'ends_on' => '2028-04-13']);
        [$class] = $this->scope($target, 'Class 9');
        $this->travelTo(CarbonImmutable::parse('2027-04-15 00:00:00', 'UTC'));
        $data = ['operation' => 'repetition', 'request_key' => '12345678-0000-4000-8000-000000000001', 'reason' => 'Synthetic repeat decision', 'class_id' => $class, 'section_label' => '', 'starts_on' => '2027-04-14', 'entries' => [['enrollment_id' => $entry->id, 'expected_revision' => 1, 'roll_mode' => 'Automatic']]];
        $service = app(EnrollmentLifecycle::class);
        $preview = $service->execute($this->admin->id, 1, $data, true);
        $this->assertSame(1, Enrollment::count());
        $data += ['source_class_revision' => $preview[0]['source_class_revision'], 'destination_class_revision' => $preview[0]['destination']['expected_revision']];
        $outcome = $service->execute($this->admin->id, 1, $data);
        $this->assertSame(ExactArithmetic::canonical($outcome), ExactArithmetic::canonical($service->execute($this->admin->id, 1, $data)));
        $destination = Enrollment::findOrFail($outcome[0]['destination_enrollment_id']);
        $this->assertSame($entry->id, $destination->previous_enrollment_id);
        $this->assertSame('Repeated', $entry->fresh()->status);
        $this->assertSame('1', $entry->fresh()->roll_number);
        $this->assertSame('1', $destination->roll_number);
        $this->assertSame('Pending', $destination->status);
        $this->assertSame(2, $destination->roll_next_number);
        $this->assertSame(2, Enrollment::count());
    }
}
