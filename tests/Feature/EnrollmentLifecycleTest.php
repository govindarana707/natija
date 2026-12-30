<?php

namespace Tests\Feature;

use App\Models\Enrollment;
use App\Models\StudentResult;
use App\Services\Results\ExactArithmetic;
use App\Services\Students\EnrollmentLifecycle;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\Process\Process;
use Tests\Support\CombinedTeacherFixtures;
use Tests\Support\PublishedResultTestCase;

class EnrollmentLifecycleTest extends PublishedResultTestCase
{
    private function prepare(): array
    {
        $this->withoutExceptionHandling();
        $run = $this->verifiedRun();
        $this->withExceptionHandling();
        $this->post('/admin/results/publication', $this->publicationPayload($run))->assertRedirect();
        DB::table('academic_sessions')->where('id', $this->f['session'])->update(['status' => 'Active']);
        $result = StudentResult::where('exam_class_id', $run->id)->where('result_status', 'Pass')->orderBy('participant_id')->firstOrFail();
        $entry = Enrollment::findOrFail($result->participant->enrollment_id);
        DB::table('classes')->where('id', $entry->class_id)->update(['progression_exam_class_id' => $run->id, 'revision' => 2]);
        $this->post('/admin/examinations/'.$this->f['exam'].'/transition', ['expected_revision' => $this->examRevision(), 'target' => 'Completed', 'reason' => 'Published source complete', 'confirmed' => 1])->assertSessionHasNoErrors();
        $this->travelTo(CarbonImmutable::parse('2027-04-15 00:00:00', 'UTC'));

        return [$run, $entry, $result];
    }

    private function promotion(Enrollment $entry): array
    {
        $target = DB::table('academic_sessions')->insertGetId(['label' => '2084', 'starts_on' => '2027-04-14', 'ends_on' => '2028-04-13']);
        [$class,$section] = $this->scope($target, 'Class 11', 'Sectioned');

        return ['operation' => 'promotion', 'request_key' => '12345678-0000-4000-8000-000000000001', 'reason' => 'Approved progression',
            'class_id' => $class, 'section_label' => $section, 'starts_on' => '2027-04-14', 'entries' => [['enrollment_id' => $entry->id, 'expected_revision' => 1, 'roll_mode' => 'Automatic']]];
    }

    private function confirmed(array $data): array
    {
        $row = app(EnrollmentLifecycle::class)->execute($this->admin->id, 1, $data, true)[0];
        $data['source_class_revision'] = $row['source_class_revision'];
        if (isset($row['destination'])) {
            $data['destination_class_revision'] = $row['destination']['expected_revision'];
        }

        return $data;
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

    public function test_published_promotion_preview_retry_conflict_and_frozen_history(): void
    {
        [$run,$entry,$result] = $this->prepare();
        $data = $this->promotion($entry);
        $service = app(EnrollmentLifecycle::class);
        $before = $result->participant->only(['enrollment_id', 'section_label', 'identity_snapshot']);
        $previewResponse = $this->post('/admin/enrollment-lifecycle/preview', $data)->assertOk();
        $previewToken = $previewResponse->viewData('token');
        $data = $this->confirmed($data);
        $this->assertSame('Active', $entry->fresh()->status);
        [$first,$second] = $this->concurrentRetry($data);
        // MySQL JSON can reorder object keys in persisted audit receipts. Compare all typed fields.
        $this->assertSame(ExactArithmetic::canonical($first), ExactArithmetic::canonical($second));
        $this->assertSame(DB::table('academic_sessions')->where('id', $entry->session_id)->value('ends_on'), $entry->fresh()->ends_on->toDateString());
        $destination = Enrollment::findOrFail($first[0]['destination_enrollment_id']);
        $this->assertSame('2027-04-14', $destination->starts_on->toDateString());
        $this->assertSame($before, $result->participant->fresh()->only(array_keys($before)));
        $this->assertSame(1, DB::table('audit_events')->where('action', 'enrollment.lifecycle_applied')->count());
        $this->assertSame(1, Enrollment::where('previous_enrollment_id', $entry->id)->whereNotNull('roll_number')->count());
        $this->assertDatabaseHas('exam_classes', ['id' => $this->f['class'], 'result_state' => 'Published']);
        try {
            $service->execute($this->admin->id, 1, array_replace($data, ['reason' => 'Conflicting reuse']));
            $this->fail('Conflict expected');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
        $this->assertSame($result->document()['identity'], $result->fresh()->document()['identity']);
        $this->get('/admin/enrollment-lifecycle')->assertOk()->assertSee('Student progression');
        $this->post('/admin/enrollment-lifecycle/apply', ['preview_token' => 'forged', 'confirmed' => 1])->assertUnprocessable();
        $this->post('/admin/enrollment-lifecycle/apply', ['preview_token' => $previewToken, 'confirmed' => 1])->assertRedirect();
        $this->assertSame(1, Enrollment::where('previous_enrollment_id', $entry->id)->whereNotNull('roll_number')->count());
    }

    public function test_promotion_before_session_end_audit_rollback_and_singleton_contention(): void
    {
        [, $entry] = $this->prepare();
        $data = $this->promotion($entry);
        $service = app(EnrollmentLifecycle::class);
        $data = $this->confirmed($data);
        $this->travelTo(CarbonImmutable::parse('2026-08-01', 'UTC'));
        try {
            $service->execute($this->admin->id, 1, $data);
            $this->fail('Date boundary expected');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
        $this->travelTo(CarbonImmutable::parse('2027-04-15', 'UTC'));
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
        $this->assertSame(0, Enrollment::whereNotNull('previous_enrollment_id')->count());
        $this->assertSame(0, DB::table('audit_events')->where('action', 'enrollment.lifecycle_applied')->count());
    }

    public function test_manual_progression_rejects_all_bulk_input_without_any_enrollment_change(): void
    {
        [$header,$entry] = $this->prepare();
        $data = $this->promotion($entry);
        $next = $header->studentResults()->where('result_status', 'Pass')->where('participant_id', '<>', $header->participants()->where('enrollment_id', $entry->id)->firstOrFail()->id)->firstOrFail();
        $data['entries'][] = ['enrollment_id' => $next->participant->enrollment_id, 'expected_revision' => 1, 'roll_mode' => 'Automatic'];
        $service = app(EnrollmentLifecycle::class);
        foreach ([$data, array_replace($data, ['entries' => array_merge($data['entries'], $data['entries'])])] as $bulk) {
            $this->postJson('/admin/enrollment-lifecycle/preview', $bulk)->assertUnprocessable();
            try {
                $service->execute($this->admin->id, 1, $bulk);
                $this->fail('The reduced workflow accepts one decision at a time.');
            } catch (HttpExceptionInterface $exception) {
                $this->assertSame(422, $exception->getStatusCode());
            }
        }
        $this->assertSame(0, Enrollment::whereNotNull('previous_enrollment_id')->count());
        $this->assertSame(2, Enrollment::whereIn('id', array_column($data['entries'], 'enrollment_id'))->where('status', 'Active')->count());
        CombinedTeacherFixtures::asTeacher($this->admin);
        $this->post('/admin/enrollment-lifecycle/preview', $data)->assertForbidden();
    }

    public function test_repeat_and_completion_make_no_pass_claim_or_configuration_dependency(): void
    {
        [$run] = $this->prepare();
        DB::table('classes')->where('id', $run->class_id)->update(['progression_exam_class_id' => null, 'revision' => 3]);
        $next = DB::table('academic_sessions')->insertGetId(['label' => '2084', 'starts_on' => '2027-04-14', 'ends_on' => '2028-04-13']);
        [$destination, $section] = $this->scope($next, 'Class 10', 'Sectioned');
        $results = StudentResult::where('exam_class_id', $run->id)->with('participant')->orderBy('participant_id')->get();
        foreach (['completion', 'repetition'] as $index => $operation) {
            $source = $results[$index]->participant->enrollment_id;
            $data = ['operation' => $operation, 'request_key' => (string) Str::uuid(),
                'reason' => 'Explicit next-session decision', 'entries' => [['enrollment_id' => $source, 'expected_revision' => 1, 'roll_mode' => 'Automatic']]];
            if ($operation === 'repetition') {
                $data += ['class_id' => $destination, 'section_label' => $section, 'starts_on' => '2027-04-14'];
            }
            app(EnrollmentLifecycle::class)->execute($this->admin->id, 1, $this->confirmed($data));
            $this->assertSame($index, Enrollment::where('previous_enrollment_id', $source)->count());
            $this->assertDatabaseHas('enrollments', ['id' => $source, 'status' => $index ? 'Repeated' : 'Completed']);
        }
        $this->assertSame([0, 0], DB::table('audit_events')->where('action', 'enrollment.lifecycle_applied')
            ->pluck('after_data')->map(fn ($json) => json_decode($json, true)['configuration_used'])->all());
    }

    public function test_repetition_completion_and_final_class_graduation_preserve_master_identity(): void
    {
        [$run] = $this->prepare();
        DB::table('classes')->where('id', $run->class_id)->update(['is_final_class' => true, 'revision' => 3]);
        $next = DB::table('academic_sessions')->insertGetId(['label' => '2084', 'starts_on' => '2027-04-14', 'ends_on' => '2028-04-13']);
        [$destination,$cohort] = $this->scope($next, 'Class 10', 'Sectioned');
        $results = StudentResult::where('exam_class_id', $run->id)->with('participant')->orderBy('participant_id')->get();
        foreach (['completion', 'graduation', 'repetition'] as $i => $operation) {
            $r = $operation === 'completion' ? $results->firstWhere('result_status', 'NG') : $results->where('result_status', 'Pass')->values()[$i - 1];
            $data = ['operation' => $operation, 'request_key' => '12345678-0000-4000-8000-00000000000'.($i + 3), 'reason' => 'Explicit end-of-year decision', 'entries' => [['enrollment_id' => $r->participant->enrollment_id, 'expected_revision' => 1, 'roll_mode' => 'Automatic']]];
            if ($operation === 'repetition') {
                $data += ['class_id' => $destination, 'section_label' => $cohort, 'starts_on' => '2027-04-14'];
            }
            $outcome = app(EnrollmentLifecycle::class)->execute($this->admin->id, 1, $this->confirmed($data));
            $this->assertSame(['completion' => 'Completed', 'graduation' => 'Graduated', 'repetition' => 'Repeated'][$operation], Enrollment::findOrFail($r->participant->enrollment_id)->status);
            $this->assertDatabaseHas('students', ['id' => $r->participant->student_id, 'status' => 'Active']);
            $this->assertSame($r->document()['identity'], $r->fresh()->document()['identity']);
        }
    }
}
