<?php

namespace Tests\Feature;

use App\Authorization\AcademicRecordReads;
use App\Models\AcademicSession;
use App\Models\SchoolClass;
use App\Models\SchoolProfile;
use App\Models\Subject;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Services\Students\EnrollStudent;
use App\Support\SectionLabel;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Support\CombinedTeacherFixtures;
use Tests\Support\Ds04DatabaseTestCase;

class Ds04AcademicsTest extends Ds04DatabaseTestCase
{
    public function test_roll_ownership_and_locked_counters_are_class_and_section_scoped(): void
    {
        $c = $this->context();
        $service = app(EnrollStudent::class);
        $payload = ['session_id' => $c['session']->id, 'class_id' => $c['class']->id, 'section_label' => ' a ', 'roll_mode' => 'Automatic', 'starts_on' => '2026-04-15', 'change_reason' => 'Synthetic entry'];
        $students = array_map(fn ($n) => $this->student('ST'.str_pad((string) $n, 6, '0', STR_PAD_LEFT)), range(1, 5));
        $first = $service->apply($c['admin']->id, 1, $students[0], $payload);
        $second = $service->apply($c['admin']->id, 1, $students[1], array_replace($payload, ['section_label' => 'B']));
        $manual = $service->apply($c['admin']->id, 1, $students[2], array_replace($payload, ['roll_mode' => 'Manual', 'roll_number' => '10']));
        $next = $service->apply($c['admin']->id, 1, $students[3], $payload);
        $this->assertSame('A', $first->section_label);
        $this->assertSame('1', $first->roll_number);
        $this->assertSame('1', $second->roll_number);
        $this->assertSame('10', $manual->roll_number);
        $this->assertSame('11', $next->roll_number);
        DB::table('enrollments')->where('id', $first->id)->update(['status' => 'Cancelled', 'ends_on' => '2026-04-15']);
        try {
            $service->apply($c['admin']->id, 1, $students[4], array_replace($payload, ['roll_mode' => 'Manual', 'roll_number' => '1']));
            $this->fail('A retained roll owner must not be replaced.');
        } catch (ValidationException $error) {
            $this->assertStringContainsString('permanently reserved', $error->getMessage());
        }
        $this->assertDatabaseCount('enrollments', 4);
        $this->assertSame(12, (int) DB::table('enrollments')->where('id', $first->id)->value('roll_next_number'));
        $sectionless = SchoolClass::create(['session_id' => $c['session']->id, 'name' => 'Class 10', 'name_normalized' => 'class 10', 'section_mode' => 'Sectionless']);
        $entry = $service->apply($c['admin']->id, 1, $students[4], array_replace($payload, ['class_id' => $sectionless->id, 'section_label' => '']));
        $this->assertSame('1', $entry->roll_number);
        $this->assertSame('', $entry->section_label);
    }

    public function test_class_revisions_and_progression_configuration_fail_closed_on_stale_or_used_evidence(): void
    {
        $c = $this->context();
        $this->actingAs($c['admin'])->withSession(['staff_auth_version' => 1]);
        $classData = ['session_id' => $c['session']->id, 'name' => 'Renamed class', 'section_mode' => 'Sectioned', 'display_order' => 2, 'expected_revision' => 1];
        $this->patch('/admin/academic-masters/class/'.$c['class']->id, $classData)->assertRedirect();
        $this->assertSame(2, $c['class']->fresh()->revision);
        $this->patchJson('/admin/academic-masters/class/'.$c['class']->id, $classData)->assertConflict();
        $this->patch('/admin/academic-masters/class/'.$c['class']->id, array_replace($classData, ['expected_revision' => 2]))->assertRedirect();
        $this->assertSame(2, $c['class']->fresh()->revision);
        $config = ['class_id' => $c['class']->id, 'expected_revision' => 2, 'is_final_class' => 1, 'progression_exam_class_id' => null, 'reason' => 'Synthetic explicit class decision', 'confirmed' => 1];
        $this->post('/admin/lifecycle-configuration', $config)->assertRedirect();
        $this->assertSame(3, $c['class']->fresh()->revision);
        $this->postJson('/admin/lifecycle-configuration', $config)->assertConflict();
        DB::table('audit_events')->insert(['actor_id' => $c['admin']->id, 'actor_kind' => 'Staff', 'action' => 'enrollment.lifecycle_applied', 'entity_type' => 'SchoolClass', 'entity_id' => $c['class']->id, 'correlation_id' => '123e4567-e89b-42d3-a456-426614174000', 'after_data' => json_encode(['source_class_id' => $c['class']->id, 'configuration_used' => 1])]);
        $this->postJson('/admin/lifecycle-configuration', array_replace($config, ['expected_revision' => 3, 'is_final_class' => 0]))->assertConflict();
        $this->assertTrue($c['class']->fresh()->is_final_class);
    }

    private function context(): array
    {
        SchoolProfile::create(['name' => 'Synthetic School', 'address' => 'Test', 'phone' => '000', 'principal_name' => 'Synthetic Principal']);
        $admin = User::forceCreate(['name' => 'Synthetic Admin', 'username' => 'ds04.admin', 'password' => 'synthetic-password', 'role' => 'Admin', 'status' => 'Active', 'auth_version' => 1, 'must_change_password' => false]);
        $session = AcademicSession::create(['label' => '2083', 'starts_on' => '2026-04-14', 'ends_on' => '2027-04-13']);
        $class = SchoolClass::create(['session_id' => $session->id, 'name' => 'Class 9', 'name_normalized' => 'class 9', 'section_mode' => 'Sectioned'])->refresh();
        $subject = Subject::create(['code' => 'SYN-MATH', 'name' => 'Synthetic Mathematics'])->refresh();

        return compact('admin', 'session', 'class', 'subject');
    }

    public function test_clean_inventory_session_uniqueness_and_direct_section_constraints(): void
    {
        $c = $this->context();
        $schema = DB::getSchemaBuilder();
        $this->assertTrue(config('session.block'));
        $this->assertTrue(config('session.encrypt'));
        $cache = app('cache')->store('database');
        $lock = $cache->lock('ds09-scope', 60);
        $this->assertTrue($lock->get());
        $this->assertFalse($cache->lock('ds09-scope', 60)->get());
        $cache->put('ds09-limit', 0, 60);
        $this->assertSame(1, $cache->increment('ds09-limit'));
        $this->assertTrue($lock->release());
        $this->assertCount(19, $schema->getTableListing(DB::connection()->getDatabaseName()));
        foreach (['sections', 'class_offerings', 'cohorts', 'subject_offerings', 'progression_policies', 'class_progression_rules', 'teachers', 'identifier_sequences', 'marks_imports', 'result_access_grants', 'jobs', 'job_batches', 'failed_jobs', 'password_reset_tokens'] as $table) {
            $this->assertFalse($schema->hasTable($table));
        }
        $second = AcademicSession::create(['label' => '2084', 'starts_on' => '2027-04-14', 'ends_on' => '2028-04-13']);
        SchoolClass::create(['session_id' => $second->id, 'name' => 'Class 9', 'name_normalized' => 'class 9']);
        $this->rejected(fn () => SchoolClass::create(['session_id' => $c['session']->id, 'name' => 'Class 9', 'name_normalized' => 'class 9']), 1062, 'uq_classes_session_name');
        $teacher = CombinedTeacherFixtures::create(['teacher_code' => 'TCH0001']);
        $row = ['teacher_user_id' => $teacher->id, 'class_id' => $c['class']->id, 'subject_id' => $c['subject']->id, 'starts_at' => '2026-01-01', 'status' => 'Active', 'reason' => 'Synthetic assignment', 'assigned_by' => $c['admin']->id];
        $this->rejected(fn () => TeacherAssignment::forceCreate($row + ['section_label' => '']), 1644, 'Section label');
        $this->rejected(fn () => TeacherAssignment::forceCreate($row + ['section_label' => 'a']), 3819, 'ck_teacher_assignments_section');
        TeacherAssignment::forceCreate($row + ['section_label' => 'A']);
        TeacherAssignment::forceCreate($row + ['section_label' => 'B']);
        $this->rejected(fn () => TeacherAssignment::forceCreate($row + ['section_label' => 'A']), 1062, 'uq_teacher_assignments_1');
        $this->rejected(fn () => DB::table('classes')->where('id', $c['class']->id)->update(['section_mode' => 'Sectionless']), 1644, 'immutable');
        $this->rejected(fn () => TeacherAssignment::forceCreate(array_replace($row, ['teacher_user_id' => $c['admin']->id, 'section_label' => 'C'])), 1452, 'fk_teacher_assignments_user');
        $this->assertSame('A', SectionLabel::forClass($c['class'], ' a '));
    }

    public function test_teacher_authorization_requires_exact_live_class_section_subject_and_session(): void
    {
        $c = $this->context();
        $teacher = CombinedTeacherFixtures::create(['teacher_code' => 'TCH0001']);
        $actor = $teacher->user;
        TeacherAssignment::forceCreate(['teacher_user_id' => $actor->id, 'class_id' => $c['class']->id, 'section_label' => 'A', 'subject_id' => $c['subject']->id, 'starts_at' => now()->subDay(), 'status' => 'Active', 'reason' => 'Synthetic assignment', 'assigned_by' => $c['admin']->id]);
        $scope = ['session_id' => $c['session']->id, 'class_id' => $c['class']->id, 'section_label' => 'A', 'subject_id' => $c['subject']->id];
        $this->assertSame(1, AcademicRecordReads::query(SchoolClass::class, $actor, $scope)->count());
        $this->assertSame(1, AcademicRecordReads::query(Subject::class, $actor, $scope)->count());
        foreach ([['section_label' => 'B'], ['section_label' => ''], ['subject_id' => 999], ['class_id' => 999], ['session_id' => 999], ['class_id' => true], ['teacher_user_id' => $actor->id]] as $change) {
            $this->assertSame(0, AcademicRecordReads::query(SchoolClass::class, $actor, array_replace($scope, $change))->count());
        }
        foreach ([['status' => 'Disabled'], ['auth_version' => 2], ['must_change_password' => 1]] as $change) {
            DB::table('users')->where('id', $actor->id)->update($change);
            $this->assertSame(0, AcademicRecordReads::query(SchoolClass::class, $actor, $scope)->count());
            DB::table('users')->where('id', $actor->id)->update(['status' => 'Active', 'auth_version' => 1, 'must_change_password' => 0]);
        }
    }

    public function test_existing_admin_pages_and_writes_use_session_scoped_classes_without_catalogues(): void
    {
        $c = $this->context();
        $this->actingAs($c['admin'])->withSession(['staff_auth_version' => 1]);
        $this->get('/admin/classes')->assertOk()->assertSee('Class 9')->assertDontSee('Add section master');
        $this->get('/admin/subjects')->assertOk()->assertSee('SYN-MATH');
        $this->post('/admin/academic-masters/class', ['session_id' => $c['session']->id, 'name' => 'Class 10', 'section_mode' => 'Sectionless', 'display_order' => 2])->assertRedirect();
        $this->assertDatabaseHas('classes', ['session_id' => $c['session']->id, 'name_normalized' => 'class 10']);
        $this->postJson('/admin/academic-masters/section', ['name' => 'A'])->assertNotFound();
        $this->postJson('/admin/academic-masters/class', ['session_id' => $c['session']->id, 'name' => 'Forged', 'section_mode' => 'Sectionless', 'status' => 'Closed'])->assertUnprocessable();
        $teacher = CombinedTeacherFixtures::create(['teacher_code' => 'TCH0001']);
        $this->actingAs($teacher->user)->withSession(['staff_auth_version' => 1]);
        $this->get('/admin/classes')->assertForbidden();
        $this->postJson('/admin/academic-masters/class', ['session_id' => $c['session']->id, 'name' => 'Forged', 'section_mode' => 'Sectionless'])->assertForbidden();
    }
}
