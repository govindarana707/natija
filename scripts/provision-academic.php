<?php

use App\Models\AcademicSession;
use App\Models\ClassOffering;
use App\Models\SchoolClass;
use App\Models\SchoolProfile;
use App\Models\Subject;
use App\Models\SubjectOffering;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Academic\AcademicStructureWrites;
use App\Services\Academic\CreatePlannedSession;
use App\Services\Academic\SessionLifecycle;
use App\Services\Examinations\ProvisionInitialGradingPolicy;
use App\Services\Results\LookupIndex;
use App\Services\Teachers\RegisterTeacher;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

try {
    if (! in_array('--execute', $argv ?? [], true)) {
        echo "Explicit local provisioning requires --execute. See docs/B17-OPERATIONAL-PROVISIONING.md.\n";
        exit(0);
    }
    require dirname(__DIR__).'/vendor/autoload.php';
    $app = require dirname(__DIR__).'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();

    if (! $app->environment('local') || config('database.default') !== 'mysql' || config('database.connections.mysql.database') !== 'natija' || ! in_array(config('database.connections.mysql.host'), ['localhost', '127.0.0.1', '::1'], true)) {
        throw new RuntimeException('Refusing unverified target');
    }
    app(LookupIndex::class)->keys();
    $before = [];
    foreach (['users', 'school_profile', 'students', 'academic_sessions', 'classes', 'subjects', 'teachers'] as $table) {
        $before[$table] = DB::table($table)->count();
    }
    DB::transaction(function () {
        SchoolProfile::whereKey(1)->lockForUpdate()->firstOrFail();
        $actor = User::where('role', 'Admin')->where('status', 'Active')->sole();
        $id = $actor->id;
        $v = $actor->auth_version;
        $session = AcademicSession::where('label', '2083')->first();
        if (! $session) {
            if (AcademicSession::where('status', 'Active')->exists()) {
                throw new RuntimeException('Existing Active session requires reconciliation');
            }$session = app(CreatePlannedSession::class)->create($id, $v, ['label' => '2083', 'starts_on' => '2026-04-14', 'ends_on' => '2027-04-13']);
        }
        if (now('Asia/Kathmandu')->toDateString() < $session->starts_on->toDateString() || now('Asia/Kathmandu')->toDateString() > $session->ends_on->toDateString()) {
            throw new RuntimeException('Session not currently eligible');
        }
        if ($session->status === 'Planned') {
            app(SessionLifecycle::class)->apply($id, $v, $session->id, 'activate', ['confirmation' => 1]);
        }
        if ($session->fresh()->status !== 'Active') {
            throw new RuntimeException('Session is not Active');
        }
        $service = app(AcademicStructureWrites::class);
        $subjects = [];
        foreach (['NEP' => 'Nepali', 'ENG' => 'English', 'MATH' => 'Mathematics', 'SCI' => 'Science', 'SOC' => 'Social Studies'] as $code => $name) {
            $s = Subject::where('code', $code)->first();
            if (! $s) {
                $s = $service->master($id, $v, 'subject', null, ['name' => $name, 'code' => $code, 'is_active' => 1]);
            }if ($s->name !== $name || ! $s->is_active) {
                throw new RuntimeException('Subject conflict');
            }$subjects[] = $s;
        }
        foreach (range(1, 5) as $n) {
            $name = 'Class '.$n;
            $c = SchoolClass::where('name_normalized', strtolower($name))->first();
            if (! $c) {
                $c = $service->master($id, $v, 'class', null, ['name' => $name, 'display_order' => $n, 'is_active' => 1]);
            }if (! $c->is_active) {
                throw new RuntimeException('Class inactive');
            }$o = ClassOffering::where('session_id', $session->id)->where('class_id', $c->id)->first();
            if (! $o) {
                $o = $service->placement($id, $v, null, ['session_id' => $session->id, 'class_id' => $c->id, 'section_mode' => 'Sectionless']);
            }if ($o->section_mode !== 'Sectionless' || $o->cohorts()->where('status', 'Active')->whereNull('section_id')->count() !== 1) {
                throw new RuntimeException('Cohort conflict');
            }foreach ($subjects as $s) {
                $so = SubjectOffering::where('class_offering_id', $o->id)->where('subject_id', $s->id)->first();
                if (! $so) {
                    $so = $service->subjectOffering($id, $v, ['session_id' => $session->id, 'class_offering_id' => $o->id, 'subject_id' => $s->id, 'requirement_kind' => 'Compulsory', 'credit_hours' => '1.00']);
                }if ($so->requirement_kind !== 'Compulsory' || $so->credit_hours !== '1.00') {
                    throw new RuntimeException('Curriculum conflict');
                }
            }
        }
        app(ProvisionInitialGradingPolicy::class)->provision($id, $v, 'Owner-approved fictional operational data provisioning');
        foreach ([['Sushila Sharma', 'Female', 'sushila.sharma'], ['Ramesh Thapa', 'Male', 'ramesh.thapa'], ['Anil Karki', 'Male', 'anil.karki'], ['Sunita Bhandari', 'Female', 'sunita.bhandari'], ['Prakash Adhikari', 'Male', 'prakash.adhikari']] as [$name,$gender,$slug]) {
            if (Teacher::where('email', $slug.'@example.test')->exists()) {
                continue;
            }app(RegisterTeacher::class)->register($id, $v, ['full_name' => $name, 'gender' => $gender, 'dob' => '1988-05-12', 'phone' => '0000000000', 'email' => $slug.'@example.test', 'address' => 'Dillibazar, Kathmandu', 'qualification' => 'Bachelor of Education', 'designation' => 'Subject Teacher', 'joining_date' => now('Asia/Kathmandu')->toDateString()]);
        }
    }, 3);
    $after = [];
    foreach (['users', 'school_profile', 'students', 'academic_sessions', 'classes', 'cohorts', 'subjects', 'subject_offerings', 'teachers', 'teacher_assignments', 'examinations', 'grading_policies'] as $t) {
        $after[$t] = DB::table($t)->count();
    }echo json_encode(['before' => $before, 'after' => $after], JSON_PRETTY_PRINT),PHP_EOL;

} catch (Throwable $error) {
    $reason = get_class($error) === RuntimeException::class ? $error->getMessage() : 'Domain operation rejected; no bypass attempted';
    fwrite(STDERR, json_encode(['stopped' => get_class($error), 'reason' => $reason], JSON_THROW_ON_ERROR).PHP_EOL);
    exit(1);
}
