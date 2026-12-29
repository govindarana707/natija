<?php

namespace Tests\Feature;

use App\Models\TeacherAssignment;
use App\Services\Teachers\CreatePlannedAssignment;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\CombinedTeacherFixtures;
use Tests\Support\TeacherManagementTestCase;

class PlannedTeacherAssignmentsTest extends TeacherManagementTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-04-15', 'UTC'));
    }

    private function input(): array
    {
        $session = $this->academicSession();
        [$offering, $cohort] = $this->scope($session);

        return ['teacher_user_id' => $this->officialTeacher()->id, 'class_offering_id' => $offering, 'cohort_id' => $cohort, 'subject_offering_id' => $this->subjectOffering($offering), 'starts_at' => '2026-05-01T00:00:00', 'ends_at' => '2026-06-01T00:00:00', 'reason' => 'Approved synthetic responsibility', 'confirmed' => '1'];
    }

    public function test_planned_creation_duplicate_prevention_and_adjacent_intervals(): void
    {
        $data = $this->input();
        $this->get('/admin/teacher-assignments/create')->assertOk()->assertSee('Add Planned Assignment')->assertSee('Sectionless');
        $this->post('/admin/teacher-assignments', $data)->assertRedirect('/admin/teacher-assignments');
        $row = TeacherAssignment::sole();
        $this->assertSame('Planned', $row->status);
        $this->assertSame('2026-05-01 00:00:00', $row->starts_at->format('Y-m-d H:i:s'));
        $this->assertSame($this->admin->id, $row->assigned_by);
        $this->assertDatabaseHas('audit_events', ['action' => 'teacher.assignment_planned', 'entity_id' => $row->id]);
        $this->postJson('/admin/teacher-assignments', $data)->assertUnprocessable();
        $data['teacher_user_id'] = $this->officialTeacher('TCH0002')->id;
        $this->postJson('/admin/teacher-assignments', $data)->assertUnprocessable();
        $data['starts_at'] = '2026-06-01T00:00:00';
        $data['ends_at'] = null;
        $this->post('/admin/teacher-assignments', $data)->assertRedirect();
        $this->assertDatabaseCount('teacher_assignments', 2);
        $this->assertDatabaseCount('users', 3);
        $this->assertSame('Planned', $row->fresh()->status);
    }

    public function test_invalid_scopes_payloads_and_historical_resources_are_rejected(): void
    {
        $data = $this->input();
        foreach ([['status' => 'Active'], ['assigned_by' => 99], ['confirmed' => 0], ['starts_at' => '2026-02-30T00:00:00'], ['ends_at' => '2026-05-01T00:00:00'], ['reason' => ' ']] as $change) {
            $this->postJson('/admin/teacher-assignments', array_replace($data, $change))->assertUnprocessable();
        }
        [$other, $cohort] = $this->scope($this->academicSession('2084'), 'Class 10');
        $this->postJson('/admin/teacher-assignments', array_replace($data, ['cohort_id' => $cohort]))->assertNotFound();
        $this->postJson('/admin/teacher-assignments', array_replace($data, ['subject_offering_id' => $this->subjectOffering($other, 'OTHER')]))->assertNotFound();
        DB::table('academic_sessions')->where('id', DB::table('class_offerings')->where('id', $data['class_offering_id'])->value('session_id'))->update(['status' => 'Completed']);
        $this->postJson('/admin/teacher-assignments', $data)->assertUnprocessable();
        $this->assertDatabaseCount('teacher_assignments', 0);
        $this->assertDatabaseCount('audit_events', 0);
        CombinedTeacherFixtures::asTeacher($this->admin);
        $this->get('/admin/teacher-assignments/create')->assertForbidden();
        $this->postJson('/admin/teacher-assignments', $data)->assertForbidden();
    }

    public function test_audit_failure_rolls_back_and_scope_lock_serializes_writes(): void
    {
        $data = $this->input();
        DB::unprepared("CREATE TRIGGER reject_assignment_audit BEFORE INSERT ON audit_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Synthetic assignment audit failure'");
        try {
            app(CreatePlannedAssignment::class)->create($this->admin->id, 1, $data);
            $this->fail('Expected rollback');
        } catch (QueryException $e) {
            $this->assertStringContainsString('Synthetic assignment audit failure', $e->getMessage());
        }
        $this->assertDatabaseCount('teacher_assignments', 0);
        DB::unprepared('DROP TRIGGER reject_assignment_audit');
        $c = config('database.connections.academic_testing');
        $pdo = new \PDO('mysql:host='.$c['host'].';port='.$c['port'].';dbname='.$c['database'], $c['username'], $c['password']);
        $pdo->beginTransaction();
        $pdo->query('SELECT id FROM cohorts WHERE id='.(int) $data['cohort_id'].' FOR UPDATE');
        DB::statement('SET SESSION innodb_lock_wait_timeout=1');
        try {
            app(CreatePlannedAssignment::class)->create($this->admin->id, 1, $data);
            $this->fail('Expected scope lock');
        } catch (QueryException $e) {
            $this->assertSame(1205, $e->errorInfo[1]);
        } finally {
            $pdo->rollBack();
        }
        $this->assertDatabaseCount('teacher_assignments', 0);
        $this->post('/admin/teacher-assignments', $data)->assertRedirect();
        $this->assertDatabaseCount('teacher_assignments', 1);
    }
}
