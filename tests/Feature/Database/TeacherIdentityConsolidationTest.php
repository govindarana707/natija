<?php

namespace Tests\Feature\Database;

use App\Models\Teacher;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\Support\AcademicDatabaseTestCase;

class TeacherIdentityConsolidationTest extends AcademicDatabaseTestCase
{
    public const EXPAND = '2026_12_29_010000_merge_teacher_profiles_into_users.php';

    public const RETIRE = '2026_12_29_010100_retire_legacy_teachers.php';

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['2026_12_22_000200_create_academic_scopes_and_curriculum.php', '2026_12_22_000400_create_teacher_assignments_and_sequences.php', '2026_12_22_001600_create_audit_events.php', '2026_12_23_000100_add_temporary_password_expiry_to_users.php'] as $file) {
            $this->migrateFile($file);
        }
    }

    private function legacyPair(): array
    {
        $admin = $this->actor();
        $user = User::forceCreate(['id' => 12, 'username' => 'synthetic.teacher', 'name' => 'Synthetic login display', 'email' => 'login@example.test', 'password' => Hash::make('Synthetic password only'), 'role' => 'Teacher', 'status' => 'Disabled', 'auth_version' => 7, 'remember_token' => 'synthetic-remember', 'must_change_password' => true, 'temporary_password_expires_at' => '2027-01-01 00:00:00']);
        $teacher = ['id' => 41, 'user_id' => $user->id, 'teacher_code' => 'TCH0007', 'full_name' => 'Synthetic official educator', 'gender' => 'Synthetic', 'dob' => '1990-01-01', 'phone' => '000', 'email' => 'profile@example.test', 'address' => 'Synthetic address', 'qualification' => 'Synthetic qualification', 'designation' => 'Teacher', 'joining_date' => '2020-01-01', 'photo_path' => 'private/synthetic.png', 'employment_status' => 'OnLeave', 'created_at' => '2025-01-01 01:02:03.123456', 'updated_at' => '2025-02-01 02:03:04.654321'];
        DB::table('teachers')->insert($teacher);
        $session = $this->academicSession();
        [$offering, $cohort] = $this->scope($session);
        $subject = $this->subjectOffering($offering);
        $assignment = ['teacher_id' => 41, 'class_offering_id' => $offering, 'cohort_id' => $cohort, 'subject_offering_id' => $subject, 'status' => 'Ended', 'starts_at' => '2026-01-01 00:00:00.123456', 'ends_at' => '2026-02-01 00:00:00.654321', 'reason' => 'Synthetic historical responsibility', 'assigned_by' => $admin];
        $id = DB::table('teacher_assignments')->insertGetId($assignment);
        DB::table('audit_events')->insert(['actor_id' => $admin, 'actor_kind' => 'Staff', 'action' => 'teacher.registered', 'entity_type' => 'Teacher', 'entity_id' => 41, 'correlation_id' => '00000000-0000-4000-8000-000000000041']);

        return compact('user', 'teacher', 'id', 'admin');
    }

    public function test_account_profile_mapping_scope_and_old_audit_survive_expansion_and_retirement(): void
    {
        $f = $this->legacyPair();
        $account = (array) DB::table('users')->find($f['user']->id);
        $assignment = (array) DB::table('teacher_assignments')->find($f['id']);
        $audit = (array) DB::table('audit_events')->first();
        $this->migrateFile(self::EXPAND);
        $new = (array) DB::table('users')->find(12);
        foreach ($account as $column => $value) {
            $this->assertSame($value, $new[$column], 'Account column changed: '.$column);
        }
        $renames = ['id' => 'legacy_teacher_id', 'email' => 'profile_email', 'created_at' => 'teacher_created_at', 'updated_at' => 'teacher_updated_at'];
        foreach ($f['teacher'] as $old => $value) {
            $column = $old === 'user_id' ? 'id' : ($renames[$old] ?? $old);
            $this->assertEquals($value, $new[$column], 'Profile column changed: '.$old);
        }
        $mapped = (array) DB::table('teacher_assignments')->find($f['id']);
        $this->assertSame(12, $mapped['teacher_user_id']);
        $this->assertSame('Teacher', $mapped['teacher_role']);
        unset($assignment['teacher_id'], $mapped['teacher_user_id'], $mapped['teacher_role']);
        $this->assertSame($assignment, $mapped);
        $this->assertSame($audit, (array) DB::table('audit_events')->where('id', $audit['id'])->first());
        $this->assertSame(1, DB::table('audit_events')->where('action', 'ds03.teacher_profiles_merged')->count());
        $this->rejected(fn () => DB::table('teacher_assignments')->where('id', $f['id'])->update(['teacher_user_id' => $f['admin']]), 1452, 'fk_teacher_assignments_user');
        $this->rejected(fn () => DB::table('users')->where('id', 12)->update(['teacher_code' => 'TCH0008']), 1644, 'Teacher identity is immutable');
        $this->rejected(fn () => DB::table('teachers')->where('id', 41)->update(['phone' => '111']), 1644, 'Legacy Teacher store is frozen');
        $this->migrateFile(self::RETIRE);
        $this->assertFalse(Schema::hasTable('teachers'));
        $this->assertSame(12, DB::table('users')->where('legacy_teacher_id', 41)->value('id'));
        $this->assertSame($account['password'], DB::table('users')->where('id', 12)->value('password'));
        $this->assertSame(1, User::whereHas('teacher')->count());
        $profile = Teacher::findOrFail(12);
        $this->assertSame('profile@example.test', $profile->email);
        $this->assertSame('login@example.test', $profile->user->email);
        $this->assertSame('2025-01-01 01:02:03.123456', $profile->created_at->format('Y-m-d H:i:s.u'));
        $this->assertSame('2025-02-01 02:03:04.654321', $profile->updated_at->format('Y-m-d H:i:s.u'));
        $this->assertArrayNotHasKey('password', $profile->toArray());
        $this->assertArrayNotHasKey('dob', User::findOrFail(12)->toArray());
    }

    public function test_unlinked_source_stops_before_any_expansion(): void
    {
        $f = $this->legacyPair();
        DB::table('teachers')->where('id', 41)->update(['user_id' => null]);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('every Teacher needs exactly one');
        try {
            (require database_path('migrations/'.self::EXPAND))->up();
        } finally {
            $this->assertFalse(Schema::hasColumn('users', 'teacher_code'));
            $this->assertTrue(Schema::hasTable('teachers'));
        }
    }

    public function test_retirement_refuses_profile_drift_and_never_drops_the_source_on_failure(): void
    {
        $this->legacyPair();
        $this->migrateFile(self::EXPAND);
        DB::table('users')->where('id', 12)->update(['phone' => 'changed']);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('profile preservation mismatch');
        try {
            (require database_path('migrations/'.self::RETIRE))->up();
        } finally {
            $this->assertTrue(Schema::hasTable('teachers'));
        }
    }
}
