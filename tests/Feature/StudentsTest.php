<?php

namespace Tests\Feature;

use App\Models\SchoolProfile;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcademicDatabaseTestCase;
use Tests\Support\CombinedTeacherFixtures;

class StudentsTest extends AcademicDatabaseTestCase
{
    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        SchoolProfile::create(['name' => 'Synthetic School', 'address' => 'Test', 'phone' => '000', 'principal_name' => 'Synthetic Principal']);
        $this->admin = User::forceCreate(['name' => 'Synthetic Admin', 'username' => 'class.admin', 'password' => 'synthetic-password',
            'role' => 'Admin', 'status' => 'Active', 'must_change_password' => false, 'auth_version' => 1]);
        $this->actingAs($this->admin)->withSession(['staff_auth_version' => 1]);
    }

    public function test_student_reads_are_projected_paginated_and_admin_only(): void
    {
        $this->get('/admin/students')->assertOk()->assertSee('No students match this selection.');
        $id = $this->student();
        DB::table('students')->where('id', $id)->update(['photo_path' => 'private/secret.png']);
        $this->get('/admin/students?search=ST')->assertOk()->assertViewHas('students', function ($rows) {
            $this->assertArrayNotHasKey('photo_path', $rows->first()->toArray());

            return true;
        });
        $this->get('/admin/students/'.$id)->assertOk()->assertSee('Student identity')->assertSee('No academic enrollments recorded.')->assertDontSee('private/secret.png');
        $this->getJson('/admin/students?status=Inactive')->assertUnprocessable();
        CombinedTeacherFixtures::asTeacher($this->admin);
        $this->get('/admin/students')->assertForbidden();
        $this->get('/admin/students/'.$id)->assertForbidden();
        $this->get('/admin/students/999999')->assertForbidden();
    }

    public function test_pagination_and_enrollment_filters_keep_identity_separate(): void
    {
        foreach (range(1, 16) as $n) {
            $this->student('ST'.str_pad((string) $n, 6, '0', STR_PAD_LEFT));
        }
        $session = $this->academicSession();
        [$offering,$cohort] = $this->scope($session);
        DB::table('enrollments')->insert($this->enrollmentRow($session, $offering, $cohort, 1, $this->admin->id));
        $this->get('/admin/students')->assertOk()->assertSee('16 matching / 16 students');
        $this->get('/admin/students?page=2')->assertOk()->assertViewHas('students', fn ($rows) => $rows->count() === 1);
        $this->get('/admin/students?session_id='.$session)->assertOk()->assertViewHas('students', fn ($rows) => $rows->total() === 1);
        $this->get('/admin/students/1')->assertOk()->assertSee('Class 9')->assertSee('Sectionless')->assertSee('Sectionless</td><td>1</td>', false);
        $this->getJson('/admin/students?search[]=forged')->assertUnprocessable();
        $this->get('/admin/students?page=999')->assertNotFound();
    }

    public function test_class_filter_controls_are_separate_and_respect_the_section_mode(): void
    {
        $session = $this->academicSession();
        [$plain, $empty] = $this->scope($session);
        [$split, $section] = $this->scope($session, 'Class 10', 'Sectioned');
        $first = $this->student();
        $second = $this->student('ST000002');
        DB::table('enrollments')->insert($this->enrollmentRow($session, $plain, $empty, $first, $this->admin->id));
        DB::table('enrollments')->insert($this->enrollmentRow($session, $split, $section, $second, $this->admin->id));

        $response = $this->get('/admin/students?class_id='.$plain.'&section_label=A')
            ->assertOk()->assertSee('1 matching / 2 students')->assertSee('ST000001')->assertDontSee('ST000002');
        $html = new \DOMDocument;
        $html->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING);
        $xpath = new \DOMXPath($html);
        $this->assertSame(1, $xpath->query('//form[@data-student-filters]//input[@name="section_label" and @disabled]')->length);
        $this->assertSame(0, $xpath->query('//form[@data-student-filters]//select/*[not(self::option)]')->length);
        $this->assertSame(1, $xpath->query('//table[@aria-labelledby="students-heading"]/tbody/tr')->length);

        $this->get('/admin/students?class_id='.$split.'&section_label=A&search=000002')
            ->assertOk()->assertSee('ST000002')->assertDontSee('ST000001');
        $this->get('/admin/students?class_id='.$split.'&section_label=B')
            ->assertOk()->assertSee('No students match this selection.');
    }

    public function test_guest_disabled_revoked_and_first_login_requests_cannot_read(): void
    {
        $this->student();
        $this->admin->auth_version = 2;
        $this->admin->save();
        $this->get('/admin/students')->assertRedirect('/login');
        $this->actingAs($this->admin)->withSession(['staff_auth_version' => 2]);
        $this->admin->status = 'Disabled';
        $this->admin->save();
        $this->get('/admin/students/1')->assertRedirect('/login');
        Auth::logout();
        $this->get('/admin/students')->assertRedirect('/login');
    }
}
