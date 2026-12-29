<?php

namespace Tests\Feature;

use App\Models\ExamClass;
use App\Models\Examination;
use App\Models\ExamSubject;
use App\Models\SchoolProfile;
use App\Models\SubjectOffering;
use App\Models\User;
use App\Services\Examinations\ConfigureExamination;
use App\Services\Examinations\ProvisionInitialGradingPolicy;
use App\Services\Examinations\RecoverOperationalExamination;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\Support\ExaminationDatabaseTestCase;

class OperationalRecoveryTest extends ExaminationDatabaseTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $ran = DB::table('migrations')->pluck('migration')->all();
        foreach (glob(database_path('migrations/2026_*.php')) as $file) {
            if (basename($file) !== '2026_12_22_000100_create_identity_and_academic_foundation.php' && ! in_array(basename($file, '.php'), $ran, true)) {
                $this->migrateFile(basename($file));
            }
        }
        SchoolProfile::create(['name' => 'Synthetic School', 'address' => 'Locality', 'phone' => '000', 'principal_name' => 'Synthetic Principal']);
        $this->admin = User::forceCreate(['name' => 'Synthetic Admin', 'username' => 'recovery.admin', 'password' => 'synthetic-only', 'role' => 'Admin', 'status' => 'Active', 'must_change_password' => false, 'auth_version' => 1]);
        $session = $this->academicSession();
        DB::table('academic_sessions')->where('id', $session)->update(['status' => 'Active']);
        $policy = app(ProvisionInitialGradingPolicy::class)->provision($this->admin->id, 1, 'Isolated approved policy');
        $exam = DB::table('examinations')->insertGetId(array_replace($this->examRow($session), ['starts_on' => '2026-12-30', 'ends_on' => '2026-12-30', 'revision' => 20, 'configuration_locked_at' => '2026-12-28 19:02:25.639265', 'symbol_year_locked_at' => '2026-12-28 19:02:25.858170']));
        DB::statement('ALTER TABLE class_offerings AUTO_INCREMENT=6');
        $number = 0;
        foreach ([7, 5, 9, 6, 10] as $i => $size) {
            [$offering,$cohort] = $this->scope($session, 'Class '.($i + 1));
            $class = DB::table('exam_classes')->insertGetId(['exam_id' => $exam, 'session_id' => $session, 'class_offering_id' => $offering, 'grading_policy_id' => $policy->id] + ($i === 0 ? ['configuration_revision' => 6, 'roster_revision' => 3, 'source_revision' => 15, 'roster_confirmed_at' => '2026-12-28 19:02:25.807743', 'roster_confirmed_by' => $this->admin->id] : []));
            $subjects = [];
            foreach (['NEP', 'ENG', 'MATH', 'SCI', 'SOC'] as $code) {
                $source = $i === 0 ? $this->subjectOffering($offering, $code, 'Compulsory') : DB::table('subject_offerings')->insertGetId(['class_offering_id' => $offering, 'subject_id' => DB::table('subjects')->where('code', $code)->value('id'), 'requirement_kind' => 'Compulsory', 'credit_hours' => '1.00']);
                DB::table('subject_offerings')->where('id', $source)->update(['credit_hours' => '1.00']);
                if ($i === 0) {
                    $fields = app(ConfigureExamination::class)->newSubjectAttributes(ExamClass::find($class), SubjectOffering::find($source), ['mode' => 'Theory', 'theory_max' => '100.00', 'theory_pass' => '35.00']);
                    $s = ExamSubject::forceCreate($fields);
                    $subjects[] = $s->id;
                    $start = CarbonImmutable::parse('2026-12-30 09:00:00', 'Asia/Kathmandu')->addMinutes(45 * (count($subjects) - 1));
                    DB::table('exam_schedules')->insert(['exam_subject_id' => $s->id, 'starts_at' => $start->utc(), 'ends_at' => $start->addMinutes(45)->utc(), 'revision' => 1]);
                }
            }
            foreach (range(1, $size) as $n) {
                $number++;
                $student = $this->student('ST'.str_pad((string) $number, 6, '0', STR_PAD_LEFT));
                $entry = DB::table('enrollments')->insertGetId($this->enrollmentRow($session, $offering, $cohort, $student, $this->admin->id) + ['status' => 'Active']);
                if ($i === 0) {
                    $p = DB::table('exam_participants')->insertGetId(['exam_id' => $exam, 'exam_class_id' => $class, 'class_offering_id' => $offering, 'cohort_id' => $cohort, 'enrollment_id' => $entry, 'student_id' => $student, 'recorded_by' => $this->admin->id, 'reason' => 'Preserved legacy fixture', 'roster_revision' => 3, 'identity_snapshot' => json_encode(['student_code' => 'ST'.str_pad((string) $number, 6, '0', STR_PAD_LEFT), 'full_name' => 'Synthetic Student', 'dob' => '2010-01-01', 'class' => 'Class 1', 'session' => '2083'])]);
                    DB::table('participant_symbols')->insert(['participant_id' => $p, 'symbol' => '2083'.str_pad((string) $number, 6, '0', STR_PAD_LEFT), 'allocation_mode' => 'Automatic', 'allocation_bs_year' => 2083, 'allocated_by' => $this->admin->id, 'allocated_at' => '2026-12-28 19:02:25']);
                    foreach ($subjects as $s) {
                        DB::table('participant_subjects')->insert(['participant_id' => $p, 'exam_class_id' => $class, 'class_offering_id' => $offering, 'cohort_id' => $cohort, 'exam_subject_id' => $s]);
                    }
                }
            }
        }
        DB::table('identifier_sequences')->insert(['kind' => 'Symbol', 'scope_key' => 'bs:2083', 'next_number' => 8]);
    }

    private function data(string $phase): array
    {
        return ['expected_revision' => 20, 'confirmed' => 1, 'reason' => 'Explicit approved local recovery', 'approval_reference' => 'B17-A01-A02-owner-approved', 'request_key' => ['subjects' => 'a1111111-0000-4000-8000-000000000001', 'schedules' => 'a1111111-0000-4000-8000-000000000002', 'finalize' => 'a1111111-0000-4000-8000-000000000003'][$phase]];
    }

    public function test_exact_recovery_retries_and_all_frozen_rows_preserved(): void
    {
        $service = app(RecoverOperationalExamination::class);
        $before = $service->snapshot();
        foreach (['subjects', 'schedules', 'finalize'] as $phase) {
            $out = $service->apply($this->admin->id, 1, $phase, $this->data($phase));
            $this->assertSame($out, $service->apply($this->admin->id, 1, $phase, $this->data($phase)));
            $this->assertSame($before, $service->snapshot());
        }
        $this->assertDatabaseCount('exam_subjects', 25);
        $this->assertDatabaseCount('exam_schedules', 25);
        $this->assertDatabaseCount('exam_participants', 37);
        $this->assertDatabaseCount('participant_symbols', 37);
        $this->assertDatabaseCount('participant_subjects', 185);
        $this->assertSame('Scheduled', Examination::find(1)->status);
        try {
            $service->apply($this->admin->id, 1, 'subjects', array_replace($this->data('subjects'), ['reason' => 'Conflicting replay']));
            $this->fail('Conflict expected');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
    }

    public function test_unauthorized_stale_and_audit_failure_recovery_roll_back(): void
    {
        $service = app(RecoverOperationalExamination::class);
        $before = $service->snapshot();
        $this->admin->forceFill(['role' => 'Teacher'])->save();
        try {
            $service->apply($this->admin->id, 1, 'subjects', $this->data('subjects'));
            $this->fail('Denied');
        } catch (AuthorizationException $e) {
            $this->assertTrue(true);
        }
        $this->admin->forceFill(['role' => 'Admin'])->save();
        DB::table('examinations')->where('id', 1)->update(['revision' => 21]);
        try {
            $service->apply($this->admin->id, 1, 'subjects', $this->data('subjects'));
            $this->fail('Stale');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame(409, $e->getStatusCode());
        }DB::table('examinations')->where('id', 1)->update(['revision' => 20]);
        $subject = DB::table('exam_subjects')->first();
        $cohort = DB::table('cohorts')->where('class_offering_id', 6)->value('id');
        $batch = DB::table('marks_batches')->insertGetId(['exam_subject_id' => $subject->id, 'exam_class_id' => 1, 'class_offering_id' => 6, 'cohort_id' => $cohort]);
        try {
            $service->apply($this->admin->id, 1, 'subjects', $this->data('subjects'));
            $this->fail('Downstream history must block');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
        DB::table('marks_batches')->where('id', $batch)->delete(); // Remove only this disposable fixture, not application history.
        $c = config('database.connections.academic_testing');
        $pdo = new \PDO('mysql:host='.$c['host'].';port='.$c['port'].';dbname='.$c['database'], $c['username'], $c['password']);
        $pdo->beginTransaction();
        $pdo->query('SELECT id FROM school_profile WHERE id=1 FOR UPDATE');
        DB::statement('SET SESSION innodb_lock_wait_timeout=1');
        try {
            $service->apply($this->admin->id, 1, 'subjects', $this->data('subjects'));
            $this->fail('Concurrent write must wait');
        } catch (QueryException $e) {
            $this->assertSame(1205, $e->errorInfo[1]);
        } finally {
            $pdo->rollBack();
        }
        DB::unprepared("CREATE TRIGGER reject_recovery_receipt BEFORE INSERT ON audit_events FOR EACH ROW BEGIN IF NEW.action='exam.operational_recovery_subjects' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='receipt failure'; END IF; END");
        try {
            $service->apply($this->admin->id, 1, 'subjects', $this->data('subjects'));
            $this->fail('Rollback');
        } catch (QueryException $e) {
            $this->assertStringContainsString('receipt failure', $e->getMessage());
        }
        $this->assertDatabaseCount('exam_subjects', 5);
        $this->assertSame(20, Examination::find(1)->revision);
        $this->assertSame($before, $service->snapshot());
    }
}
