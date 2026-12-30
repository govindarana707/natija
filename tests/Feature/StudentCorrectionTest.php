<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\ExamClass;
use App\Models\Student;
use App\Services\Students\CorrectStudent;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\CombinedTeacherFixtures;
use Tests\Support\PublishedResultTestCase;

class StudentCorrectionTest extends PublishedResultTestCase
{
    private array $fixture;

    protected function setUp(): void
    {
        parent::setUp();
        $class = $this->verifiedRun();
        $record = $class->studentResults()->orderBy('participant_id')->firstOrFail();
        $this->fixture = ['student' => $record->student_id, 'enrollment' => $record->participant->enrollment_id, 'studentResult' => $record->id, 'class' => $class->id];
    }

    private function input(array $changes = []): array
    {
        $row = Student::findOrFail($this->fixture['student']);
        $data = $row->only(['full_name', 'gender', 'guardian_name', 'guardian_contact', 'student_contact', 'address', 'email']);
        $data += ['dob' => $row->dob->format('Y-m-d'), 'admission_date' => $row->admission_date->format('Y-m-d'), 'expected_revision' => $row->identity_revision, 'reason' => 'Corrected against approved record'];

        return array_replace($data, $changes);
    }

    private function url(): string
    {
        return '/admin/students/'.$this->fixture['student'].'/identity';
    }

    public function test_correction_preserves_permanent_identity_enrollment_and_unpublished_snapshot(): void
    {
        $f = $this->fixture;
        $snapshot = DB::table('student_results')->where('id', $f['studentResult'])->value('document_snapshot');
        $enrollment = DB::table('enrollments')->where('id', $f['enrollment'])->first();
        $this->get('/admin/students/'.$f['student'].'/correct')->assertOk()->assertSee('Correct Student Identity');
        $this->patch($this->url(), $this->input(['dob' => '2011-01-01', 'email' => 'NEW@EXAMPLE.TEST']))->assertRedirect();
        $student = Student::find($f['student']);
        $this->assertSame('ST000002', $student->student_code);
        $this->assertSame(2, $student->identity_revision);
        $this->assertSame('new@example.test', $student->email);
        $this->assertSame($snapshot, DB::table('student_results')->where('id', $f['studentResult'])->value('document_snapshot'));
        $this->assertEquals($enrollment, DB::table('enrollments')->where('id', $f['enrollment'])->first());
        $audit = AuditEvent::where('action', 'student.identity_corrected')->sole();
        $this->assertSame(['changed_fields', 'identity_revision'], array_values(array_intersect(['changed_fields', 'identity_revision'], array_keys($audit->after_data))));
        $this->assertArrayNotHasKey('dob', $audit->after_data);
    }

    public function test_published_and_lookup_linked_identity_fails_closed(): void
    {
        $f = $this->fixture;
        $class = ExamClass::findOrFail($f['class']);
        $this->post('/admin/results/publication', $this->publicationPayload($class))->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('student_results', ['id' => $f['studentResult'], 'lookup_version' => 'v2']);
        config(['result_lookup.keys' => []]);
        $this->patchJson($this->url(), $this->input(['dob' => '2011-01-01']))->assertUnprocessable();
        $this->patchJson($this->url(), $this->input(['address' => 'Changed']))->assertUnprocessable();
        $this->assertSame(1, Student::find($f['student'])->identity_revision);
        $this->assertSame(0, AuditEvent::where('action', 'student.identity_corrected')->count());
    }

    public function test_reason_validation_scope_forgery_and_teacher_privacy(): void
    {
        foreach ([['reason' => ''], ['dob' => '2026-02-30'], ['student_code' => 'ST123456'], ['status' => 'Archived'], ['photo_path' => 'private/forged'], ['identity_revision' => 9], ['admission_date' => '2026-09-01']] as $change) {
            $this->patchJson($this->url(), $this->input($change))->assertUnprocessable();
        }
        CombinedTeacherFixtures::asTeacher($this->admin);
        $this->patchJson($this->url(), $this->input(['address' => 'Forged']))->assertForbidden();
        $this->patchJson('/admin/students/999999/identity', $this->input())->assertForbidden();
        $this->get('/admin/students/'.$this->fixture['student'].'/correct')->assertForbidden();
        $this->assertSame(0, AuditEvent::where('action', 'student.identity_corrected')->count());
    }

    public function test_stale_concurrent_corrections_and_audit_failure_roll_back(): void
    {
        $c = config('database.connections.academic_testing');
        $pdo = new \PDO('mysql:host='.$c['host'].';port='.$c['port'].';dbname='.$c['database'], $c['username'], $c['password']);
        $pdo->beginTransaction();
        $pdo->query('SELECT id FROM students WHERE id='.$this->fixture['student'].' FOR UPDATE');
        DB::statement('SET SESSION innodb_lock_wait_timeout=1');
        $data = $this->input(['address' => 'Changed']);
        try {
            app(CorrectStudent::class)->apply($this->admin->id, 1, $this->fixture['student'], $data);
            $this->fail('Expected lock contention');
        } catch (QueryException $e) {
            $this->assertSame(1205, $e->errorInfo[1]);
        } finally {
            $pdo->rollBack();
        }
        DB::unprepared("CREATE TRIGGER reject_identity_audit BEFORE INSERT ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic correction audit failure'");
        try {
            app(CorrectStudent::class)->apply($this->admin->id, 1, $this->fixture['student'], $data);
            $this->fail('Expected rollback');
        } catch (QueryException $e) {
            $this->assertStringContainsString('Synthetic correction audit failure', $e->getMessage());
        }
        $this->assertSame(1, Student::find($this->fixture['student'])->identity_revision);
        DB::unprepared('DROP TRIGGER reject_identity_audit');
        $this->patch($this->url(), $data)->assertRedirect();
        $this->patchJson($this->url(), $data)->assertUnprocessable();
        $this->assertSame(2, Student::find($this->fixture['student'])->identity_revision);
        $this->assertSame(1, AuditEvent::where('action', 'student.identity_corrected')->count());
    }
}
