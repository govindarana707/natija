<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\Support\TeacherManagementTestCase;

class TeacherProfileTest extends TeacherManagementTestCase
{
    protected bool $completeTeacherSchema = true;

    private User $teacherAccount;

    protected function setUp(): void
    {
        parent::setUp();
        $this->teacherAccount = $this->account(['name' => 'Synthetic Account', 'username' => 'profile.teacher', 'email' => 'registered@example.test', 'password' => 'synthetic-secret', 'remember_token' => 'PRIVATE-REMEMBER', 'role' => 'Teacher', 'status' => 'Active', 'auth_version' => 1, 'must_change_password' => false]);
        $this->officialTeacher('TCH0001', ['user_id' => $this->teacherAccount->id, 'email' => 'official@example.test']);
        $this->actingAs($this->teacherAccount)->withSession(['staff_auth_version' => 1]);
    }

    public function test_read_only_own_profile_and_real_password_form(): void
    {
        $other = $this->officialTeacher('TCH0002', ['full_name' => 'Other Private Educator']);
        $response = $this->get('/teacher/profile?teacher_id='.$other->id)->assertOk()->assertSee('Personal information')
            ->assertSee('Professional information')->assertSee('Account details')->assertSee('Synthetic Educator')
            ->assertSee('official@example.test')->assertSee('registered@example.test')->assertSee('Synthetic Degree')
            ->assertSee('Current password')->assertSee('New password')->assertSee('Confirm password')
            ->assertSee('signed-in account password')->assertSee('method="POST" action="'.route('staff.password.update').'"', false)
            ->assertDontSee('Other Private Educator')->assertDontSee('private/never-expose')->assertDontSee('PRIVATE-REMEMBER')->assertDontSee($this->teacherAccount->password)
            ->assertViewHas('profile', function ($profile) {
                $this->assertArrayNotHasKey('photo_path', $profile->toArray());
                $this->assertArrayNotHasKey('user_id', $profile->toArray());

                return true;
            });
        $html = $response->getContent();
        $this->assertMatchesRegularExpression('/href="[^" ]*\/teacher\/profile"[^>]*aria-current="page"/', $html);
        $this->assertStringNotContainsString('/admin/', $html);
        $this->assertSame(3, substr_count($html, 'type="password"'));
        preg_match('/<main\b[^>]*>(.*?)<\/main>/s', $html, $main);
        $this->assertStringContainsString('name="current_password"', $main[1]);
        $this->assertStringNotContainsString('data-password-form', $main[1]);
        $this->assertStringNotContainsString('aria-invalid="true"', $html);
        $this->assertStringNotContainsString('data-teacher-profile', $html);
        $this->assertStringNotContainsString('Frontend preview · Sample data', $html);
    }

    public function test_profile_is_read_only_local_and_requires_valid_link_and_session(): void
    {
        $this->post('/teacher/profile')->assertStatus(405);
        $this->app['env'] = 'local';
        $this->get('/teacher/profile')->assertOk();
        $this->app['env'] = 'production';
        $this->get('/teacher/profile')->assertNotFound();
        $this->app['env'] = 'testing';
        $this->teacherAccount->forceFill(['auth_version' => 2])->save();
        $this->get('/teacher/profile')->assertRedirect('/login');
        $this->actingAs($this->admin)->withSession(['staff_auth_version' => 1]);
        $this->get('/teacher/profile')->assertForbidden();
        $this->rejected(fn () => $this->admin->forceFill(['role' => 'Teacher'])->save(), 3819, 'ck_users_teacher_profile');
    }

    public function test_account_settings_navigation_preserves_real_password_destination(): void
    {
        foreach (['dashboard', 'profile'] as $page) {
            $this->get('/teacher/'.$page)->assertOk()
                ->assertSee('<a class="dropdown-item" href="'.route('teacher.profile').'">Account settings</a>', false)
                ->assertDontSee('data-preview-title="Account settings"', false);
        }
        $this->get('/teacher/profile')->assertOk()->assertSee('id="change-password-heading"', false);
        $this->actingAs($this->admin)->withSession(['staff_auth_version' => 1]);
        $this->get('/admin/dashboard')->assertOk()->assertSee('href="'.route('staff.password.edit').'"', false)
            ->assertDontSee('<a class="dropdown-item" href="'.route('teacher.profile').'">Account settings</a>', false);
    }
}
