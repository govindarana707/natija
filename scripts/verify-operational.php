<?php

use App\Models\Examination;
use App\Models\TeacherAssignment;
use App\Models\User;
use App\Services\Results\LookupIndex;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('local') || config('database.default') !== 'mysql' || config('database.connections.mysql.database') !== 'natija' || ! in_array(config('database.connections.mysql.host'), ['127.0.0.1', 'localhost', '::1'], true)) {
    throw new RuntimeException('Wrong target');
}
$tables = ['users', 'school_profile', 'classes', 'cohorts', 'subjects', 'subject_offerings', 'students', 'enrollments', 'teachers', 'teacher_assignments', 'examinations', 'exam_classes', 'exam_subjects', 'exam_schedules', 'exam_participants', 'participant_symbols', 'participant_subjects', 'marks_batches', 'student_results', 'result_runs', 'publications', 'audit_events'];
$before = [];
foreach ($tables as $t) {
    $before[$t] = DB::table($t)->count();
}
if (in_array('--replay', $argv ?? [], true)) {
    foreach (['provision-academic.php', 'provision-staff-accounts.php'] as $s) {
        $p = new Process([PHP_BINARY, base_path('scripts/'.$s), '--execute']);
        $p->setTimeout(120);
        $p->run();
        if (! $p->isSuccessful()) {
            throw new RuntimeException('Idempotency check failed');
        }
    }
    $p = new Process([PHP_BINARY, base_path('scripts/provision-operational.php'), '--execute']);
    $p->setTimeout(120);
    $p->run();
    $exam = Examination::where('code', 'EXM000001')->sole();
    $blocked = $exam->configuration_locked_at && $exam->examClasses()->whereDoesntHave('examSubjects')->exists();
    if ($blocked ? ! str_contains($p->getOutput().$p->getErrorOutput(), 'partial locked examination') : ! $p->isSuccessful()) {
        throw new RuntimeException('Expected fail-closed examination recovery gate');
    }
}
$after = [];
foreach ($tables as $t) {
    $after[$t] = DB::table($t)->count();
}if ($before !== $after) {
    throw new RuntimeException('Rerun changed persisted counts');
}
$users = User::where('role', 'Teacher')->get();
if ($users->count() !== 5 || $users->contains(fn ($u) => ! $u->must_change_password || $u->status !== 'Active' || $u->temporary_password_expires_at <= now() || password_get_info($u->getRawOriginal('password'))['algoName'] === 'unknown')) {
    throw new RuntimeException('Account security check failed');
}
$distribution = DB::table('enrollments as e')->join('students as s', 's.id', '=', 'e.student_id')->join('class_offerings as o', 'o.id', '=', 'e.class_offering_id')->join('classes as c', 'c.id', '=', 'o.class_id')->selectRaw('c.name, SUM(s.gender="Male") AS male, SUM(s.gender="Female") AS female, COUNT(*) AS total')->groupBy('c.id', 'c.name')->orderBy('c.display_order')->get();
echo json_encode(['counts' => $after, 'distribution' => $distribution, 'active_assignments' => TeacherAssignment::where('status', 'Active')->count(), 'exam' => Examination::get(['code', 'status', 'starts_on', 'ends_on']), 'accounts_security' => '5 Active Teacher accounts, mandatory change, nonexpired temporary credentials, valid hashes', 'idempotency' => in_array('--replay', $argv ?? [], true) ? 'provisioning reruns unchanged; examination readiness preserved' : 'not rerun (use --replay explicitly)', 'lookup_keys_valid' => count(app(LookupIndex::class)->keys())], JSON_PRETTY_PRINT),PHP_EOL;
