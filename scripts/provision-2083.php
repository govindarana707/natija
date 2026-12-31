<?php

// Local-only, single-use fixture for the 2083 school session.
use App\Http\Controllers\TeacherAssignmentController;
use App\Http\Requests\AcademicMasterRequest;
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
use App\Services\Students\EnrollStudent;
use App\Services\Students\RegisterStudent;
use App\Services\Teachers\CreatePlannedAssignment;
use App\Services\Teachers\RegisterTeacher;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

if (PHP_SAPI !== 'cli' || ($argv[1] ?? null) !== '--apply') {
    exit("Usage: php scripts/provision-2083.php --apply\n");
}

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

require __DIR__.'/school-workflow-2083.php';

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
    fwrite(STDERR, 'Provisioning stopped: '.$failure::class.PHP_EOL);
    exit(1);
}
