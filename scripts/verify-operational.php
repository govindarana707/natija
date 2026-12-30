<?php

use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require dirname(__DIR__).'/vendor/autoload.php';
$app = require dirname(__DIR__).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$db = DB::connection();
if (! $app->environment('local') || $db->getDriverName() !== 'mysql' || $db->getDatabaseName() !== 'natija' || ! in_array($db->getConfig('host'), ['localhost', '127.0.0.1', '::1'], true)) {
    throw new RuntimeException('Local natija database required.');
}
$tables = $db->getSchemaBuilder()->getTableListing('natija', false);
$retired = array_intersect($tables, ['sections', 'class_offerings', 'cohorts', 'subject_offerings', 'progression_policies', 'class_progression_rules', 'roll_allocations', 'enrollment_subject_choices', 'exam_types', 'exam_schedules', 'participant_symbols', 'participant_subjects', 'marks_batches', 'marks_entries', 'marks_submissions', 'submitted_marks', 'grading_policies', 'grading_bands', 'result_runs', 'subject_results', 'publications', 'result_lookup_keys', 'year_end_plans', 'year_end_plan_exams', 'identifier_sequences', 'marks_imports', 'result_access_grants', 'jobs', 'job_batches', 'failed_jobs', 'password_reset_tokens']);
if (count($tables) !== 19 || $retired) {
    throw new RuntimeException('DS09 inventory mismatch.');
}

if (! User::where('role', 'Admin')->where('status', 'Active')->exists()) {
    throw new RuntimeException('An Active Admin is required.');
}
echo json_encode(['business_tables' => 15, 'physical_tables' => 19, 'retired_academic_tables_absent' => true, 'foreign_keys' => (int) $db->selectOne('SELECT COUNT(*) n FROM information_schema.referential_constraints WHERE CONSTRAINT_SCHEMA=DATABASE()')->n], JSON_PRETTY_PRINT),PHP_EOL;
