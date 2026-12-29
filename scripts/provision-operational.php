<?php

use App\Http\Requests\RegisterStudentRequest;
use App\Models\AcademicSession;
use App\Models\ClassOffering;
use App\Models\Enrollment;
use App\Models\Examination;
use App\Models\ExamType;
use App\Models\SchoolProfile;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Services\Examinations\ConfigureExamination;
use App\Services\Examinations\CreateExamination;
use App\Services\Examinations\ExaminationLifecycle;
use App\Services\Examinations\ExaminationRoster;
use App\Services\Examinations\ExaminationScheduling;
use App\Services\Examinations\ExaminationSymbols;
use App\Services\Examinations\ExamTypes;
use App\Services\Examinations\OperationalPreparationGate;
use App\Services\Examinations\ProvisionInitialGradingPolicy;
use App\Services\Results\LookupIndex;
use App\Services\Students\EnrollStudent;
use App\Services\Students\RegisterStudent;
use App\Services\Teachers\AssignmentLifecycle;
use App\Services\Teachers\CreatePlannedAssignment;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

try {
    if (! in_array('--execute', $argv ?? [], true)) {
        echo "Explicit local provisioning requires --execute. See docs/B17-OPERATIONAL-PROVISIONING.md.\n";
        exit(0);
    }
    // Owner-approved fictional local records. No passwords or private pre-existing identities in this file.
    require dirname(__DIR__).'/vendor/autoload.php';
    $app = require dirname(__DIR__).'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();

    if (! $app->environment('local') || config('database.default') !== 'mysql' || config('database.connections.mysql.database') !== 'natija' || ! in_array(config('database.connections.mysql.host'), ['127.0.0.1', 'localhost', '::1'], true)) {
        throw new RuntimeException('Local target required');
    }
    app(LookupIndex::class)->keys();
    $actor = User::where('role', 'Admin')->where('status', 'Active')->sole();
    $a = $actor->id;
    $v = $actor->auth_version;
    $session = AcademicSession::where('status', 'Active')->sole();
    $today = now('Asia/Kathmandu')->toDateString();
    $groups = [1 => [['Aarav Thapa', 'Bibek Rana', 'Pranav Sharma'], ['Aayusha Gurung', 'Anisha Magar', 'Samiksha Bhandari', 'Prakriti Karki']], 2 => [['Ayush Poudel', 'Pratik Chaudhary'], ['Srijana Adhikari', 'Nisha BK', 'Sandhya Tamang']], 3 => [['Rohan Shrestha', 'Samir Basnet', 'Sujan Khadka', 'Anish Gurung', 'Bishal Magar'], ['Asmita Rana', 'Priyanka Thapa', 'Manisha Sharma', 'Karuna Poudel']], 4 => [['Sagar Karki', 'Niraj Adhikari', 'Nabin Chaudhary', 'Roshan BK'], ['Puja Tamang', 'Susmita Shrestha']], 5 => [['Kiran Basnet', 'Dipesh Khadka', 'Prakash Gurung', 'Abhishek Bhandari'], ['Sneha Rana', 'Roshani Thapa', 'Sabina Sharma', 'Anjali Magar', 'Menuka Poudel', 'Shreya Adhikari']]];
    $offerings = [];
    $students = [];
    DB::transaction(function () use ($groups, $session, $today, $a, $v, &$offerings, &$students) {
        SchoolProfile::whereKey(1)->lockForUpdate()->firstOrFail();
        foreach ($groups as $class => $genders) {
            $o = ClassOffering::where('session_id', $session->id)->whereHas('schoolClass', fn ($q) => $q->where('name_normalized', 'class '.$class))->sole();
            $offerings[] = $o->id;
            $cohort = $o->cohorts()->whereNull('section_id')->where('status', 'Active')->sole();
            foreach ($genders as $g => $names) {
                foreach ($names as $i => $name) {
                    $email = strtolower(str_replace(' ', '.', $name)).'@pupils.example.test';
                    $matches = Student::where('email', $email)->get();
                    if ($matches->count() > 1) {
                        throw new RuntimeException('Ambiguous provenance');
                    }$s = $matches->first();
                    if (! $s) {
                        if (Student::where('full_name', $name)->exists()) {
                            throw new RuntimeException('Existing name collision; do not overwrite');
                        }$data = ['full_name' => $name, 'dob' => (2020 - $class).'-'.str_pad((string) ($i + 1), 2, '0', STR_PAD_LEFT).'-12', 'gender' => $g === 0 ? 'Male' : 'Female', 'admission_date' => $today, 'guardian_name' => ($g === 0 ? 'Mina ' : 'Hari ').explode(' ', $name)[1], 'guardian_contact' => '0000000000', 'address' => ['Dillibazar, Kathmandu', 'Baneshwor, Kathmandu', 'Lalitpur', 'Bhaktapur', 'Kirtipur'][$i % 5], 'email' => $email];
                        Validator::make($data, (new RegisterStudentRequest)->rules())->validate();
                        $s = app(RegisterStudent::class)->register($a, $v, $data);
                    }if ($s->full_name !== $name || $s->gender !== ($g === 0 ? 'Male' : 'Female')) {
                        throw new RuntimeException('Identity mismatch');
                    }$e = Enrollment::where('student_id', $s->id)->where('session_id', $session->id)->first();
                    if (! $e) {
                        $e = app(EnrollStudent::class)->apply($a, $v, $s->id, ['session_id' => $session->id, 'class_offering_id' => $o->id, 'cohort_id' => $cohort->id, 'starts_on' => $today, 'roll_mode' => 'Automatic', 'change_reason' => 'Owner-approved fictional operational cohort']);
                    }if ($e->class_offering_id !== $o->id || $e->status !== 'Active') {
                        throw new RuntimeException('Enrollment mismatch');
                    }$students[] = $s->id;
                }
            }
        }
    }, 3);
    $teachers = ['NEP' => 'sushila.sharma', 'ENG' => 'ramesh.thapa', 'MATH' => 'anil.karki', 'SCI' => 'sunita.bhandari', 'SOC' => 'prakash.adhikari'];
    foreach ($offerings as $id) {
        $o = ClassOffering::findOrFail($id);
        $cohort = $o->cohorts()->whereNull('section_id')->sole();
        foreach ($teachers as $code => $slug) {
            DB::transaction(function () use ($o, $cohort, $code, $slug, $a, $v) {
                SchoolProfile::whereKey(1)->lockForUpdate()->firstOrFail();
                $t = Teacher::where('profile_email', $slug.'@example.test')->sole();
                $so = $o->subjectOfferings()->whereHas('subject', fn ($q) => $q->where('code', $code))->sole();
                $matches = TeacherAssignment::where('teacher_user_id', $t->id)->where('cohort_id', $cohort->id)->where('subject_offering_id', $so->id)->get();
                if ($matches->count() > 1) {
                    throw new RuntimeException('Assignment ambiguity');
                }$row = $matches->first();
                if (! $row) {
                    $row = app(CreatePlannedAssignment::class)->create($a, $v, ['teacher_user_id' => $t->id, 'class_offering_id' => $o->id, 'cohort_id' => $cohort->id, 'subject_offering_id' => $so->id, 'starts_at' => now('UTC')->addSeconds(2)->format('Y-m-d\TH:i:s'), 'ends_at' => null, 'reason' => 'Owner-approved fictional operational assignment']);
                }if ($row->status === 'Planned') {
                    $wait = now('UTC')->diffInMilliseconds($row->starts_at, false);
                    if ($wait > 5000) {
                        throw new RuntimeException('Assignment future; retry when effective');
                    }if ($wait > 0) {
                        usleep((int) (($wait + 30) * 1000));
                    }app(AssignmentLifecycle::class)->change($a, $v, $row->id, ['action' => 'activate', 'expected_updated_at' => $row->updated_at->format('Y-m-d H:i:s.u'), 'reason' => 'Explicit owner-approved activation']);
                } elseif ($row->status !== 'Active') {
                    throw new RuntimeException('Historical assignment not reusable');
                }
            }, 3);
        }
    }
    $exam = Examination::where('session_id', $session->id)->where('name_normalized', 'first terminal examination')->first();
    if (! $exam) {
        $type = ExamType::where('name_normalized', 'terminal')->first() ?? app(ExamTypes::class)->save($a, $v, null, ['name' => 'Terminal']);
        $policy = app(ProvisionInitialGradingPolicy::class)->provision($a, $v, 'Owner-approved fictional examination');
        $date = now('Asia/Kathmandu')->addDay()->toDateString();
        $exam = app(CreateExamination::class)->create($a, $v, ['session_id' => $session->id, 'class_offering_ids' => $offerings, 'exam_type_id' => $type->id, 'grading_policy_id' => $policy->id, 'name' => 'First Terminal Examination', 'starts_on' => $date, 'ends_on' => $date, 'symbol_bs_year' => 2083]);
    }
    $classes = $exam->examClasses()->orderBy('id')->get();
    if ($exam->configuration_locked_at && $classes->contains(fn ($c) => $c->examSubjects()->count() !== 5)) {
        throw new RuntimeException('Stop: partial locked examination requires separately approved recovery; no unlock or rewrite attempted');
    }
    foreach ($classes as $c) {
        if (! $c->roster_confirmed_at) {
            foreach ($teachers as $code => $slug) {
                $so = $c->classOffering->subjectOfferings()->whereHas('subject', fn ($q) => $q->where('code', $code))->sole();
                if (! $c->examSubjects()->where('subject_offering_id', $so->id)->exists()) {
                    app(ConfigureExamination::class)->subject($a, $v, $exam->id, $c->id, null, ['expected_revision' => $exam->fresh()->revision, 'subject_offering_id' => $so->id, 'mode' => 'Theory', 'theory_max' => '100.00', 'theory_pass' => '35.00']);
                }
            }
        }
    }
    DB::transaction(function () use ($exam, $a, $v) {
        app(OperationalPreparationGate::class)->check($exam);
        foreach ($exam->examClasses()->orderBy('id')->get() as $c) {
            if (! $c->roster_confirmed_at && ! $c->participants()->exists()) {
                app(ExaminationRoster::class)->apply($a, $v, $exam->id, $c->id, ['action' => 'prepare', 'expected_revision' => $exam->fresh()->revision, 'roster_revision' => $c->roster_revision, 'reason' => 'Explicit complete-class preparation', 'confirmed' => 1]);
            }
        }
        foreach ($exam->examClasses()->orderBy('id')->get() as $c) {
            foreach ($c->examSubjects()->orderBy('id')->get() as $i => $subject) {
                if (! $subject->schedule) {
                    $start = CarbonImmutable::parse($exam->starts_on->toDateString().' 09:00:00', 'Asia/Kathmandu')->addMinutes(45 * $i);
                    app(ExaminationScheduling::class)->save($a, $v, $exam->id, $c->id, ['expected_revision' => $exam->fresh()->revision, 'schedule_revision' => 0, 'exam_subject_id' => $subject->id, 'starts_at' => $start->format('Y-m-d\TH:i:s'), 'ends_at' => $start->addMinutes(45)->format('Y-m-d\TH:i:s'), 'reason' => 'Explicit preliminary schedule', 'location' => $c->classOffering->schoolClass->name]);
                }
            }
        }
        foreach ($exam->examClasses()->orderBy('id')->get() as $c) {
            if (! $c->roster_confirmed_at) {
                app(ExaminationRoster::class)->apply($a, $v, $exam->id, $c->id, ['action' => 'finalize', 'expected_revision' => $exam->fresh()->revision, 'roster_revision' => $c->roster_revision, 'reason' => 'Explicit batch finalization after scheduling', 'confirmed' => 1]);
            }
        }
        foreach ($exam->examClasses()->orderBy('id')->get() as $c) {
            foreach ($c->participants()->where('roster_status', 'Included')->get() as $p) {
                if (! $p->currentSymbol) {
                    app(ExaminationSymbols::class)->allocate($a, $v, $exam->id, $c->id, ['expected_revision' => $exam->fresh()->revision, 'participant_id' => $p->id, 'current_symbol_id' => 0, 'mode' => 'Automatic', 'reason' => 'Owner-approved symbol allocation']);
                }
            }
        }
    }, 3);
    if ($exam->fresh()->status === 'Draft') {
        app(ExaminationLifecycle::class)->transition($a, $v, $exam->id, ['expected_revision' => $exam->fresh()->revision, 'target' => 'Scheduled', 'reason' => 'Owner-approved completed preparation', 'confirmed' => 1]);
    }
    $counts = [];
    foreach (['students', 'enrollments', 'teacher_assignments', 'examinations', 'exam_classes', 'exam_subjects', 'exam_schedules', 'exam_participants', 'participant_symbols', 'participant_subjects'] as $t) {
        $counts[$t] = DB::table($t)->count();
    }echo json_encode(['counts' => $counts, 'fictional_students' => count($students), 'exam_code' => $exam->code, 'exam_status' => $exam->fresh()->status, 'earliest_marks_entry_kathmandu' => $exam->starts_on->toDateString().' 12:45:00'], JSON_PRETTY_PRINT),PHP_EOL;

} catch (Throwable $error) {
    $reason = get_class($error) === RuntimeException::class ? $error->getMessage() : 'Domain operation rejected; no bypass attempted';
    fwrite(STDERR, json_encode(['stopped' => get_class($error), 'reason' => $reason], JSON_THROW_ON_ERROR).PHP_EOL);
    exit(1);
}
