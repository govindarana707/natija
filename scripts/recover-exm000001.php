<?php

use App\Models\ExamClass;
use App\Models\Examination;
use App\Models\User;
use App\Services\Examinations\RecoverOperationalExamination;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

if (! in_array('--check', $argv ?? [], true) && (! in_array('--execute', $argv ?? [], true) || ! in_array('--confirmed', $argv ?? [], true))) {
    echo "Local approved recovery requires --execute --confirmed.\n";
    exit(0);
}
require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
try {
    if (! $app->environment('local') || config('database.default') !== 'mysql' || config('database.connections.mysql.database') !== 'natija' || ! in_array(config('database.connections.mysql.host'), ['127.0.0.1', 'localhost', '::1'], true)) {
        throw new RuntimeException('Local target verification failed');
    }
    $meta = DB::selectOne('SELECT DATABASE() AS db,VERSION() AS version,@@session.time_zone AS tz');
    if ($meta->db !== 'natija' || ! str_starts_with($meta->version, '8.4.3') || $meta->tz !== '+00:00') {
        throw new RuntimeException('MySQL/UTC verification failed');
    }
    $actor = User::where('role', 'Admin')->where('status', 'Active')->sole();
    $service = app(RecoverOperationalExamination::class);
    $before = $service->snapshot();
    if (in_array('--check', $argv ?? [], true)) {
        echo json_encode(['target' => $meta, 'exam' => Examination::findOrFail(1)->only(['id', 'code', 'status', 'revision']), 'class_revisions' => ExamClass::where('exam_id', 1)->orderBy('id')->get(['id', 'class_offering_id', 'configuration_revision', 'roster_revision', 'source_revision'])->toArray(), 'frozen_inventory' => array_map(fn ($r) => $r['count'], $before)], JSON_PRETTY_PRINT),PHP_EOL;
        exit(0);
    }
    foreach (['subjects', 'schedules', 'finalize'] as $i => $phase) {
        $data = ['expected_revision' => 20, 'confirmed' => 1, 'reason' => 'Owner-approved B17 A01/A02 local recovery', 'approval_reference' => 'B17-A01-A02-owner-approved', 'request_key' => 'b1700001-0000-4000-8000-00000000000'.($i + 1)];
        $result = $service->apply($actor->id, $actor->auth_version, $phase, $data);
        echo json_encode(['phase' => $phase, 'revision' => $result['revision'], 'preservation_verified' => $before === $service->snapshot()]),PHP_EOL;
    }
    $exam = Examination::findOrFail(1);
    $end = DB::table('exam_schedules')->whereIn('exam_subject_id', DB::table('exam_subjects')->whereIn('exam_class_id', $exam->examClasses()->select('id'))->select('id'))->max('ends_at');
    $counts = [];
    foreach (['exam_classes', 'exam_subjects', 'exam_schedules', 'exam_participants', 'participant_symbols', 'participant_subjects', 'marks_batches', 'result_runs', 'publications'] as $table) {
        $counts[$table] = DB::table($table)->count();
    }
    echo json_encode(['status' => $exam->status, 'counts' => $counts, 'earliest_marks_entry_kathmandu' => CarbonImmutable::parse($end, 'UTC')->setTimezone('Asia/Kathmandu')->format('Y-m-d H:i:s'), 'business_now' => now('Asia/Kathmandu')->format('Y-m-d H:i:s'), 'lifecycle_advanced_automatically' => false], JSON_PRETTY_PRINT),PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, json_encode(['stopped' => get_class($error), 'reason' => get_class($error) === RuntimeException::class ? $error->getMessage() : 'Recovery rejected; no bypass attempted']).PHP_EOL);
    exit(1);
}
