<?php

namespace Tests\Feature\Database;

use App\Models\Teacher;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\AcademicDatabaseTestCase;
use Tests\Support\CombinedTeacherFixtures;

class TeacherIdentityConsolidationTest extends AcademicDatabaseTestCase
{
    public function test_combined_account_has_one_scope_and_history_survives_disable(): void
    {
        $actor = $this->actor();
        $teacher = CombinedTeacherFixtures::create(['teacher_code' => 'TCH0009', 'email' => 'contact@example.test']);
        $user = User::findOrFail($teacher->id);
        $this->assertTrue($user->teacher->is($teacher));
        $this->assertTrue($teacher->user->is($user));
        $this->assertNull($user->email);
        $this->assertSame('contact@example.test', $teacher->email);
        $this->assertArrayNotHasKey('profile_email', $user->toArray());
        $this->assertSame(1, Teacher::count());
        $this->assertNull(User::find($actor)->teacher);
        $this->assertFalse(Schema::hasTable('teachers'));
        $event = ['actor_kind' => 'Staff', 'actor_id' => $teacher->id, 'action' => 'teacher.profile_checked',
            'entity_type' => 'Teacher', 'entity_id' => $teacher->id, 'correlation_id' => (string) Str::uuid()];
        DB::table('audit_events')->insert($event);
        $user->forceFill(['status' => 'Disabled', 'auth_version' => 2])->save();
        $this->assertDatabaseHas('audit_events', $event);
        $this->assertSame($user->id, Teacher::sole()->id);
    }

    public function test_missing_profiles_and_admin_profile_injection_fail_closed(): void
    {
        $this->rejected(fn () => DB::table('users')->insert(['name' => 'Incomplete', 'role' => 'Teacher', 'password' => 'synthetic', 'username' => 'teacher.x']), 3819, 'ck_users_teacher_profile');
        $admin = $this->actor();
        $this->rejected(fn () => DB::table('users')->where('id', $admin)->update(CombinedTeacherFixtures::profile()), 3819, 'ck_users_teacher_profile');
        $this->assertSame(0, Teacher::count());
        $this->assertSame(1, User::count());
    }

    public function test_teacher_identity_cannot_drift_or_be_physically_retired(): void
    {
        $teacher = CombinedTeacherFixtures::create([]);
        foreach (['teacher_code' => 'TCH9999', 'role' => 'Admin', 'id' => 99] as $column => $value) {
            $this->rejected(fn () => DB::table('users')->where('id', $teacher->id)->update([$column => $value]), 1644, 'Teacher identity is immutable');
        }
        $this->rejected(fn () => DB::table('users')->where('id', $teacher->id)->delete(), 1644, 'Retain Teacher identity');
        $this->populatedRollbackRefused();
        $this->assertSame($teacher->teacher_code, $teacher->fresh()->teacher_code);
    }
}
