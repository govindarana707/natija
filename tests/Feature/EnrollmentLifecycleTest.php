<?php

namespace Tests\Feature;

use App\Models\ClassOffering;
use App\Models\Enrollment;
use App\Models\StudentResult;
use App\Services\Students\EnrollmentLifecycle;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Process\Process;
use Tests\Support\CombinedTeacherFixtures;
use Tests\Support\PublishedResultTestCase;

class EnrollmentLifecycleTest extends PublishedResultTestCase
{
    private function prepare(): array
    {
        $this->migrateFile('2026_12_29_000100_create_lifecycle_configuration.php');
        $this->withoutExceptionHandling();
        $run = $this->verifiedRun();
        $this->withExceptionHandling();
        $this->post('/admin/results/publication', $this->publicationPayload($run))->assertRedirect();
        DB::table('academic_sessions')->where('id', $this->f['session'])->update(['status' => 'Active']);
        $this->travelTo(CarbonImmutable::parse('2026-08-01 00:00:00', 'UTC'));
        $result = StudentResult::where('result_run_id', $run->id)->where('result_status', 'Pass')->orderBy('participant_id')->firstOrFail();
        $entry = Enrollment::findOrFail($result->participant->enrollment_id);

        return [$run, $entry, $result];
    }

    private function transfer(Enrollment $entry): array
    {
        $target = collect($this->resultCohorts)->first(fn ($id) => $id !== $entry->cohort_id);

        return ['operation' => 'transfer', 'request_key' => '12345678-0000-4000-8000-000000000001', 'reason' => 'Approved transfer', 'cohort_id' => $target, 'entries' => [['enrollment_id' => $entry->id, 'expected_revision' => 1, 'configuration_revision' => 1, 'roll_mode' => 'Automatic']]];
    }

    private function concurrentRetry(array $data): array
    {
        $script = tempnam(sys_get_temp_dir(), 'natija-retry-');
        $root = base_path();
        $code = '<?php require '.var_export($root.'/vendor/autoload.php', true).'; $app=require '.var_export($root.'/bootstrap/app.php', true).'; $app->make(Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap(); $c=json_decode(getenv("NATIJA_RACE_DB"),true); if(!$app->environment("testing") || !preg_match("/^natija_academic_test_[a-f0-9]{16}$/D",$c["database"]) || !in_array($c["host"],["127.0.0.1","localhost","::1"],true)) exit(2); config(["database.connections.academic_testing"=>$c]); Illuminate\\Support\\Facades\\DB::setDefaultConnection("academic_testing"); echo "READY\\n"; flush(); try{$r=app(App\\Services\\Students\\EnrollmentLifecycle::class)->execute((int)getenv("NATIJA_RACE_ACTOR"),1,json_decode(getenv("NATIJA_RACE_DATA"),true)); echo "RESULT:".json_encode($r);}catch(Throwable $e){echo "FAILED:".get_class($e);exit(3);}';
        file_put_contents($script, $code);
        $process = new Process([PHP_BINARY, $script], base_path(), ['APP_ENV' => 'testing', 'NATIJA_RACE_DB' => json_encode(config('database.connections.academic_testing')), 'NATIJA_RACE_ACTOR' => (string) $this->admin->id, 'NATIJA_RACE_DATA' => json_encode($data)]);
        $process->setTimeout(30);
        DB::beginTransaction();
        try {
            $first = app(EnrollmentLifecycle::class)->execute($this->admin->id, 1, $data);
            $process->start();
            $ready = $process->waitUntil(fn ($type, $output) => str_contains($output, 'READY'));
            $this->assertTrue($ready, 'Concurrent worker booted safely');
            usleep(200000);
            $this->assertTrue($process->isRunning(), 'Second request waits while the first transaction owns the singleton');
            DB::commit();
            $process->wait();
            $this->assertTrue($process->isSuccessful(), $process->getOutput().$process->getErrorOutput());
            $output = $process->getOutput();
            $second = json_decode(substr($output, strpos($output, 'RESULT:') + 7), true, 512, JSON_THROW_ON_ERROR);

            return [$first, $second];
        } finally {
            if (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            if ($process->isRunning()) {
                $process->stop();
            }
            unlink($script);
        }
    }

    public function test_transfer_preview_retry_conflict_and_frozen_history(): void
    {
        [$run,$entry,$result] = $this->prepare();
        $data = $this->transfer($entry);
        $service = app(EnrollmentLifecycle::class);
        $before = $result->participant->only(['enrollment_id', 'cohort_id', 'identity_snapshot']);
        $previewResponse = $this->post('/admin/enrollment-lifecycle/preview', $data)->assertOk();
        $previewToken = $previewResponse->viewData('token');
        $service->execute($this->admin->id, 1, $data, true);
        $this->assertSame('Active', $entry->fresh()->status);
        [$first,$second] = $this->concurrentRetry($data);
        $this->assertSame($first, $second);
        $this->assertSame('2026-07-31', $entry->fresh()->ends_on->toDateString());
        $destination = Enrollment::findOrFail($first[0]['destination_enrollment_id']);
        $this->assertSame('2026-08-01', $destination->starts_on->toDateString());
        $this->assertSame($before, $result->participant->fresh()->only(array_keys($before)));
        $this->assertSame(1, DB::table('audit_events')->where('action', 'enrollment.lifecycle_applied')->count());
        $this->assertSame(1, DB::table('roll_allocations')->where('student_id', $entry->student_id)->count());
        $this->assertDatabaseCount('publications', 1);
        try {
            $service->execute($this->admin->id, 1, array_replace($data, ['reason' => 'Conflicting reuse']));
            $this->fail('Conflict expected');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
        $this->assertSame($result->identity_snapshot, $result->fresh()->identity_snapshot);
        $this->get('/admin/enrollment-lifecycle')->assertOk()->assertSee('Enrollment Lifecycle');
        $this->post('/admin/enrollment-lifecycle/apply', ['preview_token' => 'forged', 'confirmed' => 1])->assertUnprocessable();
        $this->post('/admin/enrollment-lifecycle/apply', ['preview_token' => $previewToken, 'confirmed' => 1])->assertRedirect();
        $this->assertSame(1, DB::table('roll_allocations')->where('student_id', $entry->student_id)->count());
    }

    public function test_transfer_started_today_audit_rollback_and_singleton_contention(): void
    {
        [, $entry] = $this->prepare();
        $data = $this->transfer($entry);
        $service = app(EnrollmentLifecycle::class);
        DB::table('enrollments')->where('id', $entry->id)->update(['starts_on' => '2026-08-01']);
        try {
            $service->execute($this->admin->id, 1, $data);
            $this->fail('Date boundary expected');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
        DB::table('enrollments')->where('id', $entry->id)->update(['starts_on' => '2026-04-15']);
        $c = config('database.connections.academic_testing');
        $pdo = new \PDO('mysql:host='.$c['host'].';port='.$c['port'].';dbname='.$c['database'], $c['username'], $c['password']);
        $pdo->beginTransaction();
        $pdo->query('SELECT id FROM school_profile WHERE id=1 FOR UPDATE');
        DB::statement('SET SESSION innodb_lock_wait_timeout=1');
        try {
            $service->execute($this->admin->id, 1, $data);
            $this->fail('Lock contention expected');
        } catch (QueryException $e) {
            $this->assertSame(1205, $e->errorInfo[1]);
        } finally {
            $pdo->rollBack();
        }
        DB::unprepared("CREATE TRIGGER test_receipt_failure BEFORE INSERT ON audit_events FOR EACH ROW BEGIN IF NEW.action='enrollment.lifecycle_applied' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='receipt failure'; END IF; END");
        try {
            $service->execute($this->admin->id, 1, $data);
            $this->fail('Rollback expected');
        } catch (QueryException $e) {
            $this->assertStringContainsString('receipt failure', $e->getMessage());
        }
        $this->assertSame('Active', $entry->fresh()->status);
        $this->assertDatabaseCount('roll_allocations', 0);
        $this->assertSame(0, DB::table('audit_events')->where('action', 'enrollment.lifecycle_applied')->count());
    }

    public function test_year_end_promotion_bulk_atomicity(): void
    {
        [$run,$first] = $this->prepare();
        $offering = $first->classOffering;
        $classId = $offering->class_id;
        $nextClass = DB::table('classes')->insertGetId(['name' => 'Next Class', 'name_normalized' => 'next class']);
        $rules = [['class_id' => $classId, 'next_class_id' => $nextClass, 'is_final_class' => 0], ['class_id' => $nextClass, 'next_class_id' => null, 'is_final_class' => 1]];
        $config = ['offering_id' => $offering->id, 'expected_revision' => 1, 'reason' => 'Explicit progression', 'confirmed' => 1];
        $this->post('/admin/lifecycle-configuration', $config + ['kind' => 'progression', 'rules' => $rules])->assertRedirect();
        $this->post('/admin/lifecycle-configuration', array_replace($config, ['expected_revision' => 2]) + ['kind' => 'year_end', 'exam_class_ids' => [$this->f['class']], 'final_exam_class_id' => $this->f['class']])->assertRedirect();
        $nextSession = $this->academicSession('2084');
        DB::table('academic_sessions')->where('id', $nextSession)->update(['starts_on' => '2027-04-14', 'ends_on' => '2028-04-13']);
        $dest = DB::table('class_offerings')->insertGetId(['session_id' => $nextSession, 'class_id' => $nextClass]);
        $cohort = DB::table('cohorts')->insertGetId(['class_offering_id' => $dest]);
        $this->travelTo(CarbonImmutable::parse('2027-04-14 00:00:00', 'UTC'));
        $passing = StudentResult::where('result_run_id', $run->id)->where('result_status', 'Pass')->with('participant')->get()->take(2);
        $rows = $passing->map(fn ($r) => ['enrollment_id' => $r->participant->enrollment_id, 'expected_revision' => 1, 'configuration_revision' => 3, 'roll_mode' => 'Automatic'])->all();
        $data = ['operation' => 'promotion', 'request_key' => '12345678-0000-4000-8000-000000000002', 'reason' => 'Explicit bulk promotion', 'cohort_id' => $cohort, 'starts_on' => '2027-04-14', 'entries' => $rows];
        $service = app(EnrollmentLifecycle::class);
        $bad = $data;
        $bad['entries'][1]['expected_revision'] = 999;
        try {
            $service->execute($this->admin->id, 1, $bad);
            $this->fail('Atomic rejection expected');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
        $this->assertDatabaseCount('roll_allocations', 0);
        $outcome = $service->execute($this->admin->id, 1, $data);
        $this->assertCount(2, $outcome);
        $this->assertSame($outcome, $service->execute($this->admin->id, 1, $data));
        $this->assertDatabaseHas('enrollments', ['id' => $rows[0]['enrollment_id'], 'status' => 'Promoted']);
        $this->assertDatabaseCount('roll_allocations', 2);
        $this->assertSame(2, Enrollment::where('session_id', $nextSession)->where('status', 'Pending')->count());
        $this->post('/admin/enrollment-lifecycle/preview', array_replace($data, ['entries' => array_merge($rows, $rows)]))->assertSessionHasErrors();
        CombinedTeacherFixtures::asTeacher($this->admin);
        $this->post('/admin/enrollment-lifecycle/preview', $data)->assertForbidden();
    }

    public function test_repetition_completion_and_final_class_graduation_preserve_master_identity(): void
    {
        [$run] = $this->prepare();
        $offering = ClassOffering::findOrFail($this->f['offering']);
        $base = ['offering_id' => $offering->id, 'expected_revision' => 1, 'reason' => 'Approved final class', 'confirmed' => 1];
        $this->post('/admin/lifecycle-configuration', $base + ['kind' => 'progression', 'rules' => [['class_id' => $offering->class_id, 'next_class_id' => null, 'is_final_class' => 1]]])->assertRedirect();
        $this->post('/admin/lifecycle-configuration', array_replace($base, ['expected_revision' => 2]) + ['kind' => 'year_end', 'exam_class_ids' => [$this->f['class']], 'final_exam_class_id' => $this->f['class']])->assertRedirect();
        $next = $this->academicSession('2084');
        DB::table('academic_sessions')->where('id', $next)->update(['starts_on' => '2027-04-14', 'ends_on' => '2028-04-13']);
        $dest = DB::table('class_offerings')->insertGetId(['session_id' => $next, 'class_id' => $offering->class_id]);
        $cohort = DB::table('cohorts')->insertGetId(['class_offering_id' => $dest]);
        $this->travelTo(CarbonImmutable::parse('2027-04-14 00:00:00', 'UTC'));
        $results = StudentResult::where('result_run_id', $run->id)->with('participant')->orderBy('participant_id')->get();
        foreach (['completion', 'graduation', 'repetition'] as $i => $operation) {
            $r = $operation === 'completion' ? $results->firstWhere('result_status', 'NG') : $results->where('result_status', 'Pass')->values()[$i - 1];
            $data = ['operation' => $operation, 'request_key' => '12345678-0000-4000-8000-00000000000'.($i + 3), 'reason' => 'Explicit end-of-year decision', 'entries' => [['enrollment_id' => $r->participant->enrollment_id, 'expected_revision' => 1, 'configuration_revision' => 3, 'roll_mode' => 'Automatic']]];
            if ($operation === 'repetition') {
                $data += ['cohort_id' => $cohort, 'starts_on' => '2027-04-14'];
            }
            $outcome = app(EnrollmentLifecycle::class)->execute($this->admin->id, 1, $data);
            $this->assertSame(['completion' => 'Completed', 'graduation' => 'Graduated', 'repetition' => 'Repeated'][$operation], Enrollment::findOrFail($r->participant->enrollment_id)->status);
            $this->assertDatabaseHas('students', ['id' => $r->participant->student_id, 'status' => 'Active']);
            $this->assertSame($r->identity_snapshot, $r->fresh()->identity_snapshot);
        }
    }
}
