<?php

// Local CLI companion to provision-2083.php. Use only on the five first-login fixture accounts.
// --prepare changes their passwords and verifies all five classes in one transaction.
// After independently confirming a protected database backup, use --publish <backup-reference>.
// The backup reference is the name of the verified 2083-<16 hex digits>.dpapi file without its extension.
use App\Authorization\StaffPermissions;
use App\Http\Controllers\ExaminationController;
use App\Http\Controllers\MarksEntryController;
use App\Http\Controllers\ResultController;
use App\Http\Requests\SaveMarksRequest;
use App\Models\ExamClass;
use App\Models\Examination;
use App\Models\Mark;
use App\Models\StudentResult;
use App\Models\User;
use App\Services\Results\LookupIndex;
use App\Services\Results\MarksheetPdf;
use App\Services\Results\PublicResultAccess;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

if (PHP_SAPI !== 'cli' || ! in_array($argv[1] ?? null, ['--prepare', '--publish'], true)) {
    exit("Usage: php scripts/provision-results-2083.php --prepare | --publish <backup-reference>\n");
}

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
require __DIR__.'/school-workflow-2083.php';

// Five subjects in timetable order. A null component denotes explicit absence.
const PAPERS_2083 = ['NEP', 'ENG', 'MTH', 'SCI', 'SST'];
const PRACTICE = '2083 Synthetic Marks Practice';
const SCORES = [
    1 => [[35, 39, 37, 33, 34], [49, 46, 47, 45, 48], [29, 21, 26, 25, 30], [38, 35, 44, 41, 36], [25, 18, 16, 27, 21], [42, 44, 40, 34, 41], [32, 29, 31, 27, 36]],
    2 => [[36, 37, 33, 31, 38], [19, 21, 18, 23, 27], [44, 46, 49, 45, 47], [31, 33, 28, 26, 35], [27, null, 31, 25, 30]],
    3 => [[33, 34, 29, 38, 36], [42, 41, 37, 35, 45], [47, 48, 50, 46, 45], [25, 29, 27, 26, 30], [48, 47, 50, 46, 45], [22, 24, 28, 18, 23], [31, 35, 33, 30, 37], [35, 31, 33, 30, 37], [19, 25, 0, 21, 24]],
    4 => [[23, 29, 29, 31, 25], [31, 28, 36, 40, 37], [41, 42, 38, 44, 39], [47, 49, 48, 45, 50], [14, 21, 25, 13, 27], [34, 32, 33, 29, 30]],
    5 => [[35, 37, 40, 36, 39], [44, 39, 41, 43, 40], [30, 26, 23, 34, 29], [41, 42, 46, 39, 47], [49, 47, 48, 49, 47], [22, 20, 19, 18, 23], [20, 16, 28, 22, 31], [28, 31, 29, 34, 30], [36, 34, 27, 29, 33], [24, 22, 17, 27, 25]],
];

function administrator(): User
{
    $admin = User::where(['status' => 'Active', 'role' => 'Admin'])->sole();
    ensureSchoolFixture(StaffPermissions::ready($admin), 'Admin unavailable.');
    Auth::setUser($admin);
    session()->put('staff_auth_version', $admin->auth_version);

    return $admin;
}

function movePractice(Examination $exam, string $target): void
{
    $request = schoolInput("examinations/$exam->id/transition", [
        'expected_revision' => $exam->refresh()->revision, 'target' => $target,
        'reason' => '2083 synthetic marks workflow: '.$target, 'confirmed' => 1,
    ]);
    app()->call([app(ExaminationController::class), 'transition'], ['request' => $request, 'exam' => (string) $exam->id]);
    ensureSchoolFixture($exam->refresh()->status === $target, 'Transition failed.');
}

// Keep credentials in memory. Use the web kernel for login, first password change and Teacher work.
function teacherRequest(string $path, #[SensitiveParameter] array $values = []): void
{
    static $cookies = [];
    $kernel = app(Illuminate\Contracts\Http\Kernel::class);
    Auth::forgetGuards();
    $request = Request::create('/'.$path, $values ? 'POST' : 'GET', $values, $cookies, [], ['HTTP_ACCEPT' => 'application/json']);
    if ($values) {
        $request->headers->set('X-CSRF-TOKEN', session()->token());
    }
    $response = $kernel->handle($request);
    foreach ($response->headers->getCookies() as $cookie) {
        $cookies[$cookie->getName()] = $cookie->getValue();
    }
    $kernel->terminate($request, $response);
    ensureSchoolFixture($values ? $response->isRedirect() : $response->isSuccessful(), 'Staff workflow '.$path.' HTTP '.$response->getStatusCode());
}

function firstLogin(string $private, array $names): array
{
    $paths = glob($private.'/2083-*.clixml');
    ensureSchoolFixture(count($paths) === 1, 'Expected one original teacher credential export.');
    $ps = <<<'PS'
$ErrorActionPreference='Stop'
$items=@(Import-Clixml -LiteralPath $env:SCHOOL_KEYS)
$items | ForEach-Object { [pscustomobject]@{name=$_.UserName;temporary=$_.GetNetworkCredential().Password} } | ConvertTo-Json -Compress
PS;
    $read = new Process(['powershell.exe', '-NoProfile', '-NonInteractive', '-Command', $ps], null, ['SCHOOL_KEYS' => $paths[0]]);
    ensureSchoolFixture($read->run() === 0, 'Cannot open protected logins.');
    $old = json_decode($read->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    $read->clearOutput();
    ensureSchoolFixture(array_column($old, 'name') === $names, 'Unexpected account scope.');
    $logins = [];
    foreach ($old as $row) {
        $username = $row['name'];
        $teacher = User::where(['role' => 'Teacher', 'username' => $username, 'must_change_password' => true])->sole();
        $password = bin2hex(random_bytes(24));
        $logins[] = compact('username', 'password');
        teacherRequest('login');
        teacherRequest('login', ['identifier' => $username, 'password' => $row['temporary']]);
        ensureSchoolFixture(Auth::id() === $teacher->id, 'Teacher sign-in required.');
        teacherRequest('staff/password', ['current_password' => $row['temporary'], 'password' => $password, 'password_confirmation' => $password]);
        ensureSchoolFixture(Auth::id() === $teacher->id && ! $teacher->refresh()->must_change_password && Hash::check($password, $teacher->password), 'Password change failed.');
        teacherRequest('logout', ['_token' => session()->token()]);
    }

    return $logins;
}

function classScope(ExamClass $class): array
{
    $class->refresh();

    return ['exam_id' => $class->exam_id, 'expected_exam_revision' => $class->examination->revision,
        'configuration_revision' => $class->configuration_revision, 'roster_revision' => $class->roster_revision, 'source_revision' => $class->source_revision];
}

function entries(ExamClass $class, $paper, int $grade, int $index, string $action): array
{
    $rows = [];
    foreach (Mark::where('exam_subject_id', $paper->id)->with('participant')->orderBy('participant_id')->get() as $mark) {
        $row = ['mark_id' => $mark->id, 'expected_revision' => $mark->revision];
        if ($action === 'save') {
            $roll = (int) $mark->participant->roll_snapshot;
            $score = SCORES[$grade][$roll - 1][$index];
            $row += ['theory_mark' => $score === null ? null : (string) $score, 'theory_absent' => $score === null, 'practical_mark' => null, 'practical_absent' => false];
        }
        $rows[] = $row;
    }
    ensureSchoolFixture(count($rows) === count(SCORES[$grade]), 'Unexpected paper size.');
    $data = classScope($class) + ['class_id' => $class->class_id, 'section_label' => '', 'exam_subject_id' => $paper->id, 'action' => $action, 'rows' => $rows];
    if ($action !== 'save') {
        $data['confirmed'] = 1;
    }
    if ($action === 'verify') {
        $data['reason'] = 'Admin checked synthetic marks against the exercise score sheet';
    }

    return $data;
}

function markPractice(Examination $exam, array $accounts): void
{
    $classes = $exam->examClasses()->orderBy('class_id')->get();
    foreach ($accounts as $i => $account) {
        teacherRequest('login');
        teacherRequest('login', ['identifier' => $account['username'], 'password' => $account['password']]);
        foreach ($classes as $offset => $class) {
            $paper = $class->examSubjects()->where('code_snapshot', PAPERS_2083[$i])->sole();
            foreach (['save', 'submit'] as $action) {
                teacherRequest('teacher/marks-entry', entries($class, $paper, $offset + 1, $i, $action));
            }
        }
        teacherRequest('logout', ['_token' => session()->token()]);
    }

    administrator();
    foreach ($classes as $offset => $class) {
        foreach ($class->examSubjects as $paper) {
            $request = schoolForm(schoolInput('marks-entry', entries($class, $paper, $offset + 1, 0, 'verify')), SaveMarksRequest::class);
            app()->call([app(MarksEntryController::class), 'save'], ['request' => $request]);
        }
    }
}

function processPractice(Examination $exam): void
{
    movePractice($exam, 'Processing');
    foreach ($exam->examClasses as $class) {
        $scope = classScope($class) + ['exam_class_id' => $class->id, 'confirmed' => 1];
        app()->call([app(ResultController::class), 'process'], ['request' => schoolInput('results/process', $scope + ['request_key' => (string) Str::uuid()])]);
        checkPractice($class->refresh());
        $generation = $class->result_generation;
        app()->call([app(ResultController::class), 'verify'], ['request' => schoolInput("results/$generation/verify", classScope($class) + ['confirmed' => 1, 'exam_class_id' => $class->id, 'reason' => 'Synthetic marks, competition ranks and weighted GPA independently reconciled']), 'generation' => (string) $generation]);
        ensureSchoolFixture($class->refresh()->result_state === 'Verified', 'Class verification incomplete.');
    }
}

// Independent score-sheet checks: decimal component boundaries and competition ties.
// Processing itself calls MeritRanking's recursive Merge Sort.
function checkPractice(ExamClass $class): void
{
    $grade = (int) str_replace('Class ', '', $class->schoolClass->name);
    $roster = $class->studentResults()->get();
    ensureSchoolFixture($roster->count() === count(SCORES[$grade]), 'Incomplete output.');
    foreach ($roster as $row) {
        $doc = $row->document();
        $roll = (int) $doc['identity']['roll_number'];
        $expected = SCORES[$grade][$roll - 1];
        $sum = $credits = 0;
        $pass = true;
        foreach ($doc['subjects'] as $paper) {
            $key = array_search($paper['configuration']['code_snapshot'], PAPERS_2083, true);
            ensureSchoolFixture($key !== false, 'Unknown subject.');
            $score = $expected[$key];
            [$gradeCode,$points] = match (true) {
                $score === null || $score < 17.5 => ['NG', 0],
                $score < 20 => ['D', 160], $score < 25 => ['C', 200], $score < 30 => ['C+', 240],
                $score < 35 => ['B', 280], $score < 40 => ['B+', 320], $score < 45 => ['A', 360],
                default => ['A+', 400],
            };
            $credit = (int) $paper['configuration']['credit_hours'];
            $pass = $pass && $points > 0;
            $sum += $credit * $points;
            $credits += $credit;
            ensureSchoolFixture($paper['grade_code'] === $gradeCode && (int) $paper['subject_obtained'] === ($score ?? 0)
                && (bool) $paper['marks']['theory_absent'] === ($score === null), 'Subject check failed.');
        }
        $rank = null;
        if ($pass) {
            $rank = 1;
            foreach (SCORES[$grade] as $other) {
                if (min($other) >= 17.5 && array_sum($other) > array_sum($expected)) {
                    $rank++;
                }
            }
        }
        $gpa = $pass ? number_format(round($sum / $credits) / 100, 2, '.', '') : null;
        ensureSchoolFixture(count($doc['subjects']) === 5 && $row->gpa_display === $gpa && $row->rank_number === $rank
            && (float) $row->obtained_total === (float) array_sum($expected)
            && $row->result_status === ($pass ? 'Pass' : 'NG'), 'Grade, GPA or competition rank mismatch.');
    }
}

function publicProof(Examination $exam): void
{
    Auth::forgetGuards();
    $access = app(PublicResultAccess::class);
    $rows = StudentResult::whereIn('exam_class_id', $exam->examClasses()->pluck('id'))->with('participant.student')->get();
    ensureSchoolFixture($rows->count() === 37, 'Expected 37 published results.');
    session()->start();
    session()->invalidate();
    session()->regenerateToken();
    session()->save();
    $sessionId = session()->getId();
    try {
        foreach ($rows as $row) {
            // Issuing a grant saves and closes the Laravel session. Reopen it for the next lookup.
            session()->start();
            $tuple = app(LookupIndex::class)->canonical($exam->code, $row->participant->symbol, $row->participant->student->dob->toDateString());
            $token = $access->issue($sessionId, $tuple);
            $sheet = $access->view($sessionId, $token);
            ensureSchoolFixture($sheet['identity']['symbol'] === $tuple['symbol'] && $sheet['totals'] === $row->document()['totals'], 'Lookup evidence mismatch.');
            $pdf = app(MarksheetPdf::class)->render($sheet);
            ensureSchoolFixture(str_starts_with($pdf, '%PDF-') && str_contains($pdf, '%%EOF'), 'Invalid PDF.');
            $access->view($sessionId, $token);
        }
    } finally {
        session()->invalidate();
    }
}

function publishPractice(Examination $exam, string $reference): void
{
    $classes = $exam->examClasses()->get();
    ensureSchoolFixture($classes->count() === 5 && $classes->every(fn ($class) => $class->result_state === 'Verified'), 'Verified classes required.');
    foreach ($classes as $class) {
        checkPractice($class);
        $request = schoolInput('results/publication', classScope($class) + [
            'exam_class_id' => $class->id, 'confirmed' => 1, 'result_generation' => $class->result_generation,
            'class_revision' => $class->revision, 'grant_epoch' => $class->grant_epoch, 'action' => 'publish',
            'reason' => 'Publish fictional school results for local academic testing',
            'backup_confirmed' => 1, 'backup_reference' => $reference.'-class-'.$class->class_id,
        ]);
        app()->call([app(ResultController::class), 'publication'], ['request' => $request]);
        ensureSchoolFixture($class->refresh()->isPublished(), 'Publication failed.');
    }
    movePractice($exam, 'Completed');
    publicProof($exam);
}

function preparePractice(User $admin, Examination $base, string $private, string $file): void
{
    $now = now('Asia/Kathmandu');
    $day = $now->toDateString();
    ensureSchoolFixture($base->status === 'Scheduled' && $base->starts_on->toDateString() > $day
        && $now->format('H:i') >= '15:01' && $now->format('H:i') < '23:55'
        && $base->session->status === 'Active' && $base->session->label === '2083' && ! Examination::where('name', PRACTICE)->exists(),
        'Expected the original future paper and a completed practice window in session 2083.');
    $classes = $base->examClasses()->orderBy('class_id')->get();
    ensureSchoolFixture($classes->count() === 5 && $base->participants()->count() === 37, 'Unexpected fixture.');
    $papers = $classes->first()->examSubjects()->orderBy('subject_id')->get();
    ensureSchoolFixture($papers->pluck('code_snapshot')->all() === PAPERS_2083, 'Subject order mismatch.');
    $names = [];
    foreach ($papers as $paper) {
        $teacher = User::findOrFail(DB::table('teacher_assignments')->where('subject_id', $paper->subject_id)->whereIn('class_id', $classes->pluck('class_id'))->where('status', 'Active')->distinct()->soleValue('teacher_user_id'));
        ensureSchoolFixture($teacher->role === 'Teacher' && $teacher->must_change_password && ! $teacher->temporaryPasswordIsExpired(), 'Expected unexpired first login.');
        ensureSchoolFixture($teacher->username === STAFF_2083[count($names)][2], 'Unexpected staff identity.');
        $names[] = $teacher->username;
    }
    // A scheduled source cannot be rescheduled. The five short papers use the actual local day.
    $practice = scheduleTerminal($admin, $base->session_id, $classes->pluck('class_id')->all(), $papers->pluck('subject_id')->all(), $day);
    movePractice($practice, 'In Progress');
    movePractice($practice, 'Marks Entry');
    Auth::forgetGuards();
    session()->invalidate();
    $accounts = firstLogin($private, $names);
    saveTeacherLogins($file, $accounts);
    markPractice($practice, $accounts);
    processPractice($practice);
    echo "Verified $practice->code\n";
}

$connection = DB::connection();
ensureSchoolFixture(app()->environment('local') && PHP_OS_FAMILY === 'Windows' && $connection->getDriverName() === 'mysql'
   && $connection->getDatabaseName() === 'natija' && in_array($connection->getConfig('host'), ['127.0.0.1', 'localhost', '::1'], true)
   && $connection->selectOne('SELECT DATABASE() AS actual_database')->actual_database === $connection->getDatabaseName()
   && ! $connection->getConfig('url') && ! app()->isDownForMaintenance(), 'Local development only.');
$private = getenv('LOCALAPPDATA').'/NATIJA/TeacherLogins';
$file = $private.'/practice-'.bin2hex(random_bytes(8)).'.clixml';
try {
    $actor = administrator();
    $base = Examination::where('code', 'EXM000001')->sole();
    ensureSchoolFixture($base->name === 'First Terminal Examination' && $base->session->label === '2083', 'Original synthetic fixture missing.');
    if ($argv[1] === '--prepare') {
        DB::transaction(fn () => preparePractice($actor, $base, $private, $file));
        echo "Private teacher logins: $file\n";
    } else {
        $practice = Examination::where('name', PRACTICE)->where('session_id', $base->session_id)->sole();
        $ref = $argv[2] ?? '';
        ensureSchoolFixture(preg_match('/\A2083-[a-f0-9]{16}\z/D', $ref) && is_file(dirname($private).'/Backups/'.$ref.'.dpapi'), 'Supply the verified backup reference.');
        DB::transaction(fn () => publishPractice($practice, $ref));
        echo "Published and checked $practice->code\n";
    }
} catch (Throwable $e) {
    if (is_file($file) && ! User::whereIn('username',array_column(STAFF_2083,2))->where('must_change_password',false)->exists()) {
        unlink($file);
    }
    fwrite(STDERR,'Stopped: '.get_class($e).' at '.basename($e->getFile()).':'.$e->getLine()."\n");
    exit(1);
}
