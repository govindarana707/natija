<?php

// Local-only, single-use fixture for the 2083 school session.
use App\Http\Controllers\ExaminationController;
use App\Http\Controllers\ExaminationWorkflowController;
use App\Http\Controllers\TeacherAssignmentController;
use App\Http\Requests\AcademicMasterRequest;
use App\Http\Requests\ConfigureExamSubjectRequest;
use App\Http\Requests\CreateExaminationRequest;
use App\Http\Requests\CreateTeacherAssignmentRequest;
use App\Http\Requests\RegisterStudentRequest;
use App\Http\Requests\RegisterTeacherRequest;
use App\Http\Requests\StoreAcademicSessionRequest;
use App\Http\Requests\StudentEnrollmentRequest;
use App\Models\Examination;
use App\Models\SchoolProfile;
use App\Models\User;
use App\Services\Academic\AcademicStructureWrites;
use App\Services\Academic\CreatePlannedSession;
use App\Services\Academic\SessionLifecycle;
use App\Services\Examinations\ConfigureExamination;
use App\Services\Examinations\CreateExamination;
use App\Services\Examinations\OperationalPreparationGate;
use App\Services\Students\EnrollStudent;
use App\Services\Students\RegisterStudent;
use App\Services\Teachers\CreatePlannedAssignment;
use App\Services\Teachers\RegisterTeacher;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

if (PHP_SAPI !== 'cli' || ($argv[1] ?? null) !== '--apply') {
    exit("Usage: php scripts/provision-2083.php --apply\n");
}

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

function ensureSchoolFixture(bool $condition, string $message): void
{
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

// Use the same route context, normalization, authorization and validation as the forms.
function schoolInput(string $path, array $fields, ?string $form = null): array|Request
{
    $request = Request::create('/admin/'.$path, 'POST', $fields);
    $route = app('router')->getRoutes()->match($request);
    $request->setRouteResolver(fn () => $route);
    $request->setUserResolver(fn () => Auth::user());
    $request->setLaravelSession(app('session.store'));

    if (! $form) {
        return $request;
    }

    $input = FormRequest::createFrom($request, new $form);
    $input->setContainer(app())->setRedirector(app('redirect'));
    $input->validateResolved();

    return $input->validated();
}

function saveTeacherLogins(string $path, array $logins): void
{
    // Export-Clixml protects PSCredential passwords with the current Windows user's DPAPI key.
    $script = <<<'PS'
$ErrorActionPreference = 'Stop'
$records = [Console]::In.ReadToEnd() | ConvertFrom-Json
$accounts = foreach ($record in $records) {
    $secret = [Security.SecureString]::new()
    foreach ($letter in $record.password.ToCharArray()) { $secret.AppendChar($letter) }
    $secret.MakeReadOnly()
    [pscredential]::new($record.username, $secret)
}
$accounts | Export-Clixml -LiteralPath $env:NATIJA_CREDENTIAL_PATH -NoClobber
$check = @(Import-Clixml -LiteralPath $env:NATIJA_CREDENTIAL_PATH)
if ($check.Count -ne 5) { throw 'Account count mismatch' }
for ($i = 0; $i -lt 5; $i++) {
    if ($check[$i].UserName -cne $records[$i].username -or $check[$i].GetNetworkCredential().Password -cne $records[$i].password) {
        throw 'Credential check failed'
    }
}
PS;
    $process = new Process(['powershell.exe', '-NoProfile', '-NonInteractive', '-Command', $script], null, ['NATIJA_CREDENTIAL_PATH' => $path]);
    $process->setInput(json_encode($logins, JSON_THROW_ON_ERROR));
    ensureSchoolFixture($process->run() === 0, 'Private credential export failed.');
}

const STAFF_2083 = [
    ['NEP', 'Nepali', 'sarita.nepali', 'Sarita Koirala', 'Female', '1987-03-18', 'M.Ed. Nepali'],
    ['ENG', 'English', 'nabin.english', 'Nabin Rai', 'Male', '1993-09-26', 'B.Ed. English'],
    ['MTH', 'Mathematics', 'anita.math', 'Anita Chaudhary', 'Female', '1991-07-04', 'M.Ed. Mathematics'],
    ['SCI', 'Science', 'roshan.science', 'Roshan Gurung', 'Male', '1989-10-12', 'B.Sc., B.Ed.'],
    ['SST', 'Social Studies', 'sushila.social', 'Sushila Shrestha', 'Female', '1985-05-22', 'M.A. Sociology, B.Ed.'],
];

// Given name, gender, guardian given name and shared surname. Contacts are deliberately non-dialable.
const PUPILS_2083 = [
    1 => [
        ['Aarav', 'Male', 'Bimala', 'Adhikari'], ['Saanvi', 'Female', 'Anil', 'Shrestha'],
        ['Yangchen', 'Female', 'Pema', 'Sherpa'], ['Ishan', 'Male', 'Sangita', 'Yadav'],
        ['Reema', 'Female', 'Harka', 'Magar'], ['Sujal', 'Male', 'Laxmi', 'Maharjan'], ['Kusum', 'Female', 'Bishnu', 'B.K.'],
    ],
    2 => [
        ['Nima', 'Male', 'Dawa', 'Tamang'], ['Aayusha', 'Female', 'Sunil', 'Thapa'],
        ['Samira', 'Female', 'Nusrat', 'Ansari'], ['Prabin', 'Male', 'Geeta', 'Karki'], ['Ritu', 'Female', 'Rajesh', 'Sah'],
    ],
    3 => [
        ['Rohan', 'Male', 'Sita', 'Poudel'], ['Ashmita', 'Female', 'Madan', 'Gurung'],
        ['Niraj', 'Male', 'Chandra', 'Limbu'], ['Pranisha', 'Female', 'Roshani', 'Bajracharya'],
        ['Sagar', 'Male', 'Deepak', 'Rana'], ['Manish', 'Male', 'Babita', 'Jha'],
        ['Anusha', 'Female', 'Suresh', 'Giri'], ['Kiran', 'Male', 'Meena', 'Pariyar'], ['Purnima', 'Female', 'Kamal', 'Rai'],
    ],
    4 => [
        ['Bikash', 'Male', 'Sabina', 'Moktan'], ['Saloni', 'Female', 'Chandrika', 'Chaudhary'],
        ['Aman', 'Male', 'Hari', 'Joshi'], ['Rajiv', 'Male', 'Pramila', 'Khadka'],
        ['Pasang', 'Female', 'Lhakpa', 'Lama'], ['Sandeep', 'Male', 'Suraj', 'Sunar'],
    ],
    5 => [
        ['Kritika', 'Female', 'Lila', 'Bhattarai'], ['Saurav', 'Male', 'Parvati', 'Bista'],
        ['Srijana', 'Female', 'Dinesh', 'Dangol'], ['Kabir', 'Male', 'Razia', 'Miya'],
        ['Diksha', 'Female', 'Keshav', 'Bhandari'], ['Rojina', 'Female', 'Nirmala', 'Nepali'],
        ['Dipesh', 'Male', 'Saraswati', 'Tamang'], ['Aarohi', 'Female', 'Ram', 'Kushwaha'],
        ['Bibek', 'Male', 'Sabitri', 'Basnet'], ['Sudipa', 'Female', 'Lalita', 'Ghale'],
    ],
];

const NEIGHBOURHOODS = ['Bharatpur-10, Chitwan', 'Ratnanagar-2, Chitwan', 'Bharatpur-11, Chitwan', 'Gaindakot-4, Nawalpur', 'Bharatpur-7, Chitwan', 'Khairahani-6, Chitwan', 'Bharatpur-12, Chitwan'];

function addPupils(User $actor, int $sessionId, int $grade, int $classId): void
{
    $pupils = PUPILS_2083[$grade];
    shuffle($pupils);
    $cutoff = CarbonImmutable::parse('2026-04-14')->subYears(5 + $grade);
    foreach ($pupils as $index => [$name, $gender, $guardian, $surname]) {
        $student = app(RegisterStudent::class)->register($actor->id, $actor->auth_version, schoolInput('students', [
            'full_name' => "$name $surname", 'gender' => $gender,
            'dob' => $cutoff->subDays(random_int(0, 363))->toDateString(),
            'admission_date' => '2026-04-15', 'guardian_name' => "$guardian $surname",
            'guardian_contact' => sprintf('98XX-2083-%d%02d', $grade, $index + 1),
            'address' => NEIGHBOURHOODS[array_rand(NEIGHBOURHOODS)],
        ], RegisterStudentRequest::class));

        app(EnrollStudent::class)->apply($actor->id, $actor->auth_version, $student->id, schoolInput("students/$student->id/enrollments", [
            'session_id' => $sessionId, 'class_id' => $classId, 'section_label' => '',
            'starts_on' => '2026-04-15', 'roll_mode' => 'Automatic',
            'change_reason' => 'Initial admission for 2083 BS',
        ], StudentEnrollmentRequest::class));
    }
}

function scheduleTerminal(User $actor, int $sessionId, array $classes, array $subjects): Examination
{
    $exam = app(CreateExamination::class)->create($actor->id, $actor->auth_version, schoolInput('examinations', [
        'session_id' => $sessionId, 'name' => 'First Terminal Examination', 'type_code' => 'Terminal',
        'starts_on' => '2027-01-10', 'ends_on' => '2027-01-14', 'symbol_bs_year' => 2083, 'class_ids' => $classes,
    ], CreateExaminationRequest::class));

    $url = "examinations/$exam->id";
    $cohorts = $exam->examClasses()->orderBy('class_id')->get();
    $revision = fn () => ['expected_revision' => $exam->refresh()->revision];
    foreach ($cohorts as $cohort) {
        foreach ($subjects as $index => $subject) {
            $input = schoolInput("$url/classes/$cohort->id/subjects", $revision() + [
                'subject_id' => $subject, 'credit_hours' => ['4', '4', '5', '4', '3'][$index],
                'mode' => 'Theory', 'theory_max' => '50', 'theory_pass' => '17.50',
            ], ConfigureExamSubjectRequest::class);
            app(ConfigureExamination::class)->subject($actor->id, $actor->auth_version, $exam->id, $cohort->id, null, $input);
        }
    }

    app(OperationalPreparationGate::class)->check($exam->refresh());
    $perform = function ($cohort, string $action, array $values) use ($url, $exam, $revision) {
        $request = schoolInput("$url/classes/$cohort->id/$action", $revision() + $values);
        app()->call([app(ExaminationWorkflowController::class), $action], [
            'request' => $request, 'exam' => (string) $exam->id, 'class' => (string) $cohort->id,
        ]);
    };
    $roster = fn ($cohort, $action) => $perform($cohort, 'roster', [
        'action' => $action, 'roster_revision' => $cohort->refresh()->roster_revision,
        'reason' => 'Reviewed compulsory coverage for 2083', 'confirmed' => 1,
    ]);

    // Scheduling and finalization validate the entire examination across classes.
    foreach ($cohorts as $cohort) {
        $roster($cohort, 'prepare');
    }
    foreach ($cohorts as $cohort) {
        foreach ($cohort->examSubjects()->orderBy('subject_id')->get() as $i => $paper) {
            $date = '2027-01-'.(10 + $i);
            $perform($cohort, 'schedule', [
                'schedule_revision' => $paper->schedule_revision ?? 0, 'exam_subject_id' => $paper->id,
                'starts_at' => $date.'T10:00:00', 'ends_at' => $date.'T11:30:00',
                'location' => 'Room '.(100 + array_search($cohort->class_id, $classes, true)),
                'reason' => 'First terminal morning timetable', 'confirmed' => 1,
            ]);
        }

    }
    foreach ($cohorts as $cohort) {
        $roster($cohort, 'finalize');
        foreach ($cohort->participants()->where('roster_status', 'Included')->orderBy('id')->get() as $participant) {
            $perform($cohort, 'symbols', ['mode' => 'Automatic', 'participant_id' => $participant->id, 'reason' => 'First terminal registration', 'confirmed' => 1]);
        }
    }

    $request = schoolInput("$url/transition", $revision() + [
        'target' => 'Scheduled', 'reason' => 'Timetable, participants and symbols confirmed', 'confirmed' => 1,
    ]);
    app()->call([app(ExaminationController::class), 'transition'], ['request' => $request, 'exam' => (string) $exam->id]);

    return $exam->refresh();
}

function verifyCoverage(Examination $exam, array $classes): void
{
    foreach ($classes as $grade => $classId) {
        $enrolled = DB::table('enrollments')->join('students', 'students.id', '=', 'enrollments.student_id')
            ->where('class_id', $classId)->where('enrollments.status', 'Active')
            ->where('section_label', '')->orderByRaw('CAST(roll_number AS UNSIGNED)')
            ->get(['gender', 'roll_number']);
        $expected = collect(PUPILS_2083[$grade])->pluck(1)->countBy()->sortKeys();
        ensureSchoolFixture($expected->all() === $enrolled->countBy('gender')->sortKeys()->all()
            && $enrolled->pluck('roll_number')->map(fn ($number) => (int) $number)->all() === range(1, count(PUPILS_2083[$grade])),
            'Check class demographics and roll ownership.');
    }

    $papers = DB::table('exam_subjects')->join('exam_classes', 'exam_classes.id', '=', 'exam_subjects.exam_class_id')
        ->where('exam_classes.exam_id', $exam->id)->where('requirement_kind', 'Compulsory')
        ->whereNotNull('exam_subjects.starts_at')->whereNotNull('exam_subjects.ends_at');
    ensureSchoolFixture($papers->count() === 25, 'Incomplete timetable.');
}

function provisionSchool(string $file): void
{
    SchoolProfile::whereKey(1)->lockForUpdate()->firstOrFail();
    ensureSchoolFixture(! DB::table('academic_sessions')->where('label', '2083')->exists(), 'Session 2083 already exists.');
    $admin = User::where(['role' => 'Admin', 'status' => 'Active'])->lockForUpdate()->sole();
    ensureSchoolFixture(! $admin->must_change_password, 'Complete Admin setup first.');
    Auth::setUser($admin);
    session()->put('staff_auth_version', $admin->auth_version);
    $actor = $admin;

    $session = app(CreatePlannedSession::class)->create($actor->id, $actor->auth_version, schoolInput('academic-sessions', [
        'label' => '2083', 'starts_on' => '2026-04-14', 'ends_on' => '2027-04-13',
    ], StoreAcademicSessionRequest::class));
    app(SessionLifecycle::class)->apply($actor->id, $actor->auth_version, $session->id, 'activate', ['confirmation' => 1]);

    $masters = app(AcademicStructureWrites::class);
    $classes = [];
    foreach (array_keys(PUPILS_2083) as $grade) {
        $classes[$grade] = $masters->master($actor->id, $actor->auth_version, 'class', null, schoolInput('academic-masters/class', [
            'name' => "Class $grade", 'session_id' => $session->id, 'section_mode' => 'Sectionless', 'display_order' => $grade,
        ], AcademicMasterRequest::class))->id;
        addPupils($actor, $session->id, $grade, $classes[$grade]);
    }

    $logins = $assignments = $subjects = [];
    foreach (STAFF_2083 as $i => [$code,$subject,$username,$name,$gender,$dob,$qualification]) {
        $subjects[$i] = $masters->master($actor->id, $actor->auth_version, 'subject', null, schoolInput('academic-masters/subject', [
            'name' => $subject, 'code' => $code,
        ], AcademicMasterRequest::class))->id;

        $issued = app(RegisterTeacher::class)->register($actor->id, $actor->auth_version, schoolInput('teachers', [
            'username' => $username, 'full_name' => $name, 'gender' => $gender, 'dob' => $dob,
            'phone' => '98XX-2083-00'.($i + 1), 'address' => NEIGHBOURHOODS[$i],
            'qualification' => $qualification, 'designation' => "$subject Teacher", 'joining_date' => '2026-04-14',
        ], RegisterTeacherRequest::class));
        $logins[] = ['username' => $issued->user->username, 'password' => $issued->takePassword()];
        foreach ($classes as $classId) {
            // Assignment policy rejects backdating. Activate only after the real start time.
            $start = CarbonImmutable::now('UTC')->addSeconds(3)->startOfSecond();
            $assignments[] = app(CreatePlannedAssignment::class)->create($actor->id, $actor->auth_version, schoolInput('teacher-assignments', [
                'teacher_user_id' => $issued->user->id, 'class_id' => $classId, 'section_label' => '',
                'subject_id' => $subjects[$i], 'starts_at' => $start->format('Y-m-d\TH:i:s'),
                'ends_at' => '2027-04-13T18:14:59', 'reason' => 'Compulsory subject teaching for 2083', 'confirmed' => 1,
            ], CreateTeacherAssignmentRequest::class));
        }
    }
    $exam = scheduleTerminal($actor, $session->id, $classes, $subjects);

    foreach ($assignments as $assignment) {
        $delay = $assignment->starts_at->getTimestamp() - time();
        if ($delay > 0) {
            sleep($delay);
        }
        $request = schoolInput("teacher-assignments/$assignment->id/lifecycle", [
            'action' => 'activate', 'expected_updated_at' => $assignment->refresh()->updated_at->format('Y-m-d H:i:s.u'),
            'confirmed' => 1, 'reason' => 'Begin class teaching for 2083',
        ]);
        app()->call([app(TeacherAssignmentController::class), 'lifecycle'], ['request' => $request, 'assignment' => (string) $assignment->id]);
    }

    ensureSchoolFixture($exam->status === 'Scheduled' && $exam->examClasses()->whereNotNull('roster_confirmed_at')->count() === 5, 'Incomplete examination.');
    $cohorts = $exam->examClasses()->pluck('id');
    $roster = DB::table('exam_participants')->whereIn('exam_class_id', $cohorts)->where('roster_status', 'Included');
    ensureSchoolFixture($roster->count() === 37 && $roster->distinct()->count('symbol') === 37, 'Incomplete symbol allocation.');
    $marks = DB::table('marks')->whereIn('exam_class_id', $cohorts);
    ensureSchoolFixture($marks->count() === 185 && $marks->where('status', 'Pending')->whereNull('theory_mark')->whereNull('practical_mark')->count() === 185, 'Expected empty marks.');
    ensureSchoolFixture(DB::table('teacher_assignments')->whereIn('class_id', $classes)->where('status', 'Active')->count() === 25, 'Incomplete teacher coverage.');
    verifyCoverage($exam, $classes);
    saveTeacherLogins($file, $logins);
}

$connection = DB::connection();
$local = getenv('LOCALAPPDATA');
ensureSchoolFixture(app()->environment('local') && PHP_OS_FAMILY === 'Windows' && $local && $connection->getDriverName() === 'mysql'
    && $connection->getDatabaseName() === 'natija' && in_array($connection->getConfig('host'), ['127.0.0.1', 'localhost', '::1'], true)
    && $connection->selectOne('SELECT DATABASE() AS current_schema_name')->current_schema_name === $connection->getDatabaseName() && ! $connection->getConfig('url') && ! $app->isDownForMaintenance(), 'Local development only.');
$directory = $local.'/NATIJA/TeacherLogins';
if (! is_dir($directory) && ! mkdir($directory, 0700, true)) {
    exit("Cannot create private directory.\n");
}
$file = $directory.'/2083-'.bin2hex(random_bytes(8)).'.clixml';
try {
    DB::transaction(fn () => provisionSchool($file));
    echo "Scheduled. Private teacher logins: $file\n";
} catch (Throwable $failure) {
    if (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
    if (is_file($file)) {
        unlink($file);
    }
    fwrite(STDERR,'Provisioning stopped: '.$failure::class.PHP_EOL);
    exit(1);
}
