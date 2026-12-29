<?php

namespace Tests\Feature\Auth;

use App\Http\Middleware\EnsureStaffRole;
use App\Http\Middleware\EnsureStaffSession;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Tests\Support\CombinedStaffLifecycleTestCase;
use Tests\Support\CombinedTeacherFixtures;

class TeacherAssignmentScopeTest extends CombinedStaffLifecycleTestCase
{
    private User $admin;

    private User $owner;

    private User $other;

    private Teacher $teacher;

    private Teacher $otherTeacher;

    private TeacherAssignment $assignment;

    private TeacherAssignment $otherAssignment;

    private array $context;

    private int $sectionB;

    private int $cohortB;

    private int $otherSession;

    private array $sectionless;

    private CarbonImmutable $instant;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['2026_12_22_000200_create_academic_scopes_and_curriculum.php',
            '2026_12_22_000300_create_rolls_and_enrollments.php',
            '2026_12_22_000400_create_teacher_assignments_and_sequences.php'] as $file) {
            $this->migrateFile($file);
        }
        $this->instant = CarbonImmutable::parse('2026-04-15 12:00:00.123456', 'UTC');
        $this->travelTo($this->instant);
        $this->admin = $this->account();
        $this->owner = $this->account(['username' => 'scope.owner', 'email' => null, 'role' => 'Teacher']);
        $this->other = $this->account(['username' => 'scope.other', 'email' => null, 'role' => 'Teacher']);
        $this->teacher = $this->profile($this->owner, 'TCH0001');
        $this->otherTeacher = $this->profile($this->other, 'TCH0002');
        $session = $this->academicSession();
        $this->otherSession = $this->academicSession('2084');
        $class = DB::table('classes')->insertGetId(['name' => 'Class 9', 'name_normalized' => 'class 9']);
        $offering = DB::table('class_offerings')->insertGetId(['session_id' => $session, 'class_id' => $class, 'section_mode' => 'Sectioned']);
        $sectionA = DB::table('sections')->insertGetId(['name' => 'A', 'name_normalized' => 'a']);
        $this->sectionB = DB::table('sections')->insertGetId(['name' => 'B', 'name_normalized' => 'b']);
        $cohort = DB::table('cohorts')->insertGetId(['class_offering_id' => $offering, 'section_id' => $sectionA]);
        $this->cohortB = DB::table('cohorts')->insertGetId(['class_offering_id' => $offering, 'section_id' => $this->sectionB]);
        $subject = $this->subjectOffering($offering, 'MATH-9', 'Compulsory');
        $this->context = ['session_id' => $session, 'class_offering_id' => $offering, 'cohort_id' => $cohort,
            'subject_offering_id' => $subject, 'section_id' => $sectionA];
        $this->assignment = $this->assign($this->teacher, $this->context);
        $this->otherAssignment = $this->assign($this->otherTeacher, array_replace($this->context, ['cohort_id' => $this->cohortB, 'section_id' => $this->sectionB]));
        [$plainOffering, $plainCohort] = $this->scope($session, 'Class 10');
        $plainSubject = $this->subjectOffering($plainOffering, 'MATH-10', 'Compulsory');
        $this->sectionless = ['session_id' => $session, 'class_offering_id' => $plainOffering, 'cohort_id' => $plainCohort,
            'subject_offering_id' => $plainSubject, 'section_id' => null];
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        parent::tearDown();
    }

    private function profile(User $user, string $code): Teacher
    {
        return CombinedTeacherFixtures::create(['user_id' => $user->id, 'teacher_code' => $code, 'full_name' => 'Synthetic Teacher',
            'gender' => 'Test label', 'dob' => '1990-01-01', 'phone' => '0000000000', 'address' => 'Test Address',
            'qualification' => 'Test qualification', 'designation' => 'Test teacher', 'joining_date' => '2025-01-01']);
    }

    private function assign(Teacher $teacher, array $context): TeacherAssignment
    {
        return TeacherAssignment::forceCreate(['teacher_user_id' => $teacher->id, 'class_offering_id' => $context['class_offering_id'],
            'cohort_id' => $context['cohort_id'], 'subject_offering_id' => $context['subject_offering_id'],
            'starts_at' => $this->instant->subHour(), 'status' => 'Active', 'reason' => 'Synthetic assignment', 'assigned_by' => $this->admin->id])->fresh();
    }

    private function assertScope(?User $actor, mixed $scope, array $expected): void
    {
        $this->assertSame($expected, TeacherAssignment::query()->accessibleTo($actor, $scope)->orderBy('id')->pluck('id')->all());
        $this->assertSame($expected !== [], Gate::forUser($actor)->allows('viewAny', [TeacherAssignment::class, $scope]));
        $this->assertSame(in_array($this->assignment->id, $expected, true), Gate::forUser($actor)->allows('view', [$this->assignment, $scope]));
        $this->assertSame(in_array($this->otherAssignment->id, $expected, true), Gate::forUser($actor)->allows('view', [$this->otherAssignment, $scope]));
    }

    public function test_valid_owner_read_uses_full_scope_and_never_mutates_assignments(): void
    {
        $before = DB::table('teacher_assignments')->orderBy('id')->get()->toJson();
        $this->assertScope($this->owner, $this->context, [$this->assignment->id]);
        $this->assertScope($this->owner, array_map('strval', $this->context), [$this->assignment->id]);
        $this->assertScope($this->other, $this->context, []);
        $this->assertScope($this->admin, $this->context, []);
        $this->assertScope(null, $this->context, []);
        foreach (['create', 'update', 'delete'] as $ability) {
            $this->assertSame($ability === 'create', Gate::forUser($this->admin)->allows($ability, $this->assignment));
            $this->assertFalse(Gate::forUser($this->owner)->allows($ability, $this->assignment));
        }
        $this->assertSame($before, DB::table('teacher_assignments')->orderBy('id')->get()->toJson());
    }

    public function test_wrong_session_class_cohort_section_and_subject_are_denied(): void
    {
        $otherSubject = $this->subjectOffering($this->context['class_offering_id'], 'SCI-9', 'Compulsory');
        foreach ([['session_id' => $this->otherSession], ['class_offering_id' => $this->sectionless['class_offering_id']],
            ['cohort_id' => $this->cohortB], ['section_id' => $this->sectionB], ['section_id' => null],
            ['subject_offering_id' => $otherSubject], ['subject_offering_id' => $this->sectionless['subject_offering_id']]] as $change) {
            $this->assertScope($this->owner, array_replace($this->context, $change), []);
        }
        $foreignScope = array_replace($this->context, ['cohort_id' => $this->cohortB, 'section_id' => $this->sectionB]);
        $this->assertScope($this->owner, $foreignScope, []);
        $this->assertScope($this->other, $foreignScope, [$this->otherAssignment->id]);
        $forged = clone $this->otherAssignment;
        $forged->teacher_user_id = $this->teacher->id;
        $forged->cohort_id = $this->assignment->cohort_id;
        $this->assertFalse(Gate::forUser($this->owner)->allows('view', [$forged, $this->context]));
    }

    public function test_missing_malformed_and_forged_scope_never_becomes_an_unrestricted_query(): void
    {
        foreach (array_keys($this->context) as $key) {
            $missing = $this->context;
            unset($missing[$key]);
            $this->assertScope($this->owner, $missing, []);
        }
        foreach ([null, [], 'invalid', false, array_replace($this->context, ['teacher_user_id' => $this->otherTeacher->id])] as $invalid) {
            $this->assertScope($this->owner, $invalid, []);
        }
        foreach ([0, -1, true, 1.0, [], '1 OR 1=1', '999999999999999999999999999', 999999] as $id) {
            $this->assertScope($this->owner, array_replace($this->context, ['cohort_id' => $id]), []);
        }
        $this->assertSame(0, TeacherAssignment::query()->accessibleTo($this->owner)->count());
        $this->assertFalse(Gate::forUser($this->owner)->allows('view', $this->assignment));
    }

    public function test_start_is_inclusive_end_is_exclusive_with_microsecond_precision(): void
    {
        $end = $this->instant->addHour();
        DB::table('teacher_assignments')->where('id', $this->assignment->id)->update(['starts_at' => $this->instant->format('Y-m-d H:i:s.u'), 'ends_at' => $end->format('Y-m-d H:i:s.u')]);
        foreach ([[$this->instant->subMicrosecond(), []], [$this->instant, [$this->assignment->id]],
            [$end->subMicrosecond(), [$this->assignment->id]], [$end, []], [$end->addMicrosecond(), []]] as [$time, $expected]) {
            $this->travelTo($time);
            $this->assertScope($this->owner, $this->context, $expected);
        }
        DB::table('teacher_assignments')->where('id', $this->assignment->id)->update(['ends_at' => null]);
        $this->travelTo($end->addDays(2));
        $this->assertScope($this->owner, $this->context, [$this->assignment->id]);
    }

    public function test_planned_ended_cancelled_future_and_expired_assignments_are_denied(): void
    {
        foreach (['Planned', 'Ended', 'Cancelled'] as $status) {
            DB::table('teacher_assignments')->where('id', $this->assignment->id)->update(['status' => $status]);
            $this->assertScope($this->owner, $this->context, []);
        }
        DB::table('teacher_assignments')->where('id', $this->assignment->id)->update(['status' => 'Active', 'starts_at' => $this->instant->addDay()->format('Y-m-d H:i:s.u')]);
        $this->assertScope($this->owner, $this->context, []);
        DB::table('teacher_assignments')->where('id', $this->assignment->id)->update(['starts_at' => $this->instant->subHours(2)->format('Y-m-d H:i:s.u'), 'ends_at' => $this->instant->subHour()->format('Y-m-d H:i:s.u')]);
        $this->assertScope($this->owner, $this->context, []);
    }

    public function test_link_and_live_account_checks_do_not_trust_cached_profiles_or_principals(): void
    {
        $this->owner->load('teacher');
        $this->rejected(fn () => DB::table('users')->where('id', $this->owner->id)->update(['teacher_code' => null]), 1644, 'Teacher identity is immutable');
        $this->rejected(fn () => DB::table('users')->where('id', $this->owner->id)->update(['role' => 'Admin']), 1644, 'Teacher identity is immutable');
        foreach ([['status' => 'Disabled'], ['auth_version' => 2],
            ['must_change_password' => 1, 'temporary_password_expires_at' => $this->instant->addDay()->format('Y-m-d H:i:s.u')]] as $change) {
            DB::table('users')->where('id', $this->owner->id)->update($change);
            $this->assertScope($this->owner, $this->context, []);
            DB::table('users')->where('id', $this->owner->id)->update(['status' => 'Active', 'role' => 'Teacher', 'auth_version' => 1, 'must_change_password' => 0, 'temporary_password_expires_at' => null]);
        }
        $unsupported = clone $this->owner;
        $unsupported->role = 'Student';
        $this->assertScope($unsupported, $this->context, []);
        $this->assertScope($this->owner, $this->context, [$this->assignment->id]);
    }

    public function test_sectionless_requires_explicit_null_and_cannot_alias_a_section(): void
    {
        $plain = $this->assign($this->teacher, $this->sectionless);
        $this->assertScope($this->owner, $this->sectionless, [$plain->id]);
        foreach ([0, $this->context['section_id'], $this->sectionB] as $section) {
            $this->assertScope($this->owner, array_replace($this->sectionless, ['section_id' => $section]), []);
        }
        $this->assertScope($this->owner, $this->context, [$this->assignment->id]);
    }

    public function test_reassignment_changes_access_without_retargeting_historical_rows(): void
    {
        $original = $this->assignment->getAttributes();
        DB::transaction(function (): void {
            DB::table('teacher_assignments')->where('id', $this->assignment->id)->update(['status' => 'Ended', 'ends_at' => $this->instant->format('Y-m-d H:i:s.u')]);
            $replacement = $this->assign($this->otherTeacher, $this->context);
            $replacement->starts_at = $this->instant;
            $replacement->save();
        });
        $replacement = TeacherAssignment::where('cohort_id', $this->context['cohort_id'])->where('status', 'Active')->firstOrFail();
        $this->assertScope($this->owner, $this->context, []);
        $this->assertScope($this->other, $this->context, [$replacement->id]);
        $historical = $this->assignment->fresh();
        foreach (['id', 'teacher_user_id', 'assigned_by', 'starts_at', 'reason'] as $field) {
            $this->assertSame($original[$field], $historical->getRawOriginal($field));
        }
        $this->assertSame('Ended', $historical->status);
        $this->assertSame(3, TeacherAssignment::count());
    }

    public function test_closed_historical_cohort_does_not_cancel_or_move_responsibility(): void
    {
        DB::table('cohorts')->where('class_offering_id', $this->context['class_offering_id'])->update(['status' => 'Closed']);
        DB::table('class_offerings')->where('id', $this->context['class_offering_id'])->update(['section_mode' => 'Sectionless']);
        $newCohort = DB::table('cohorts')->insertGetId(['class_offering_id' => $this->context['class_offering_id']]);
        $this->assertScope($this->owner, $this->context, [$this->assignment->id]);
        $this->assertScope($this->owner, array_replace($this->context, ['cohort_id' => $newCohort, 'section_id' => null]), []);
        $this->assertSame($this->context['cohort_id'], $this->assignment->fresh()->cohort_id);
    }

    public function test_existing_http_session_and_password_boundaries_protect_the_policy(): void
    {
        Route::get('/_assignment-scope/{assignment}', function (Request $request, TeacherAssignment $assignment) {
            Gate::authorize('view', [$assignment, $request->only(['session_id', 'class_offering_id', 'cohort_id', 'subject_offering_id', 'section_id'])]);

            return response()->noContent();
        })->middleware(['web', 'auth', EnsureStaffSession::class, EnsureStaffRole::class.':Teacher']);
        $url = '/_assignment-scope/'.$this->assignment->id.'?'.http_build_query($this->context);
        $this->signIn($this->owner);
        $this->get($url)->assertNoContent();
        $this->get('/_assignment-scope/'.$this->assignment->id)->assertForbidden();
        $foreign = array_replace($this->context, ['cohort_id' => $this->cohortB, 'section_id' => $this->sectionB, 'teacher_user_id' => $this->otherTeacher->id]);
        $this->get('/_assignment-scope/'.$this->otherAssignment->id.'?'.http_build_query($foreign))->assertForbidden();
        $this->withSession(['staff_auth_version' => 0]);
        $this->get($url)->assertRedirect('/login');
        $this->owner->forceFill(['must_change_password' => true, 'temporary_password_expires_at' => $this->instant->addDay()])->save();
        $this->signIn($this->owner->fresh());
        $this->get($url)->assertRedirect(route('staff.password-required'));
        $this->post('/logout');
        $this->get($url)->assertRedirect('/login');
    }
}
