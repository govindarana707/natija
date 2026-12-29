<?php

namespace Tests\Feature\Auth;

use App\Models\SchoolProfile;
use App\Models\User;
use App\Services\Staff\StaffAccounts;
use Illuminate\Support\Facades\DB;
use Tests\Support\CombinedStaffLifecycleTestCase;

class StaffLastAdminConcurrencyTest extends CombinedStaffLifecycleTestCase
{
    public function test_competing_admin_disables_serialize_on_the_school_row_and_preserve_one_active_admin(): void
    {
        $this->assertTrue(function_exists('proc_open'), 'The concurrency check requires PHP process support.');
        SchoolProfile::create(['name' => 'Synthetic School', 'address' => 'Test Address', 'phone' => '0000000000', 'principal_name' => 'Synthetic Principal']);
        $first = $this->account();
        $second = $this->account(['username' => 'second.admin', 'email' => null]);
        $root = var_export(base_path(), true);
        $source = <<<'PHP'
<?php
$root = __ROOT__;
require $root.'/vendor/autoload.php';
$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$config = json_decode(getenv('NATIJA_CHILD_DB'), true, flags: JSON_THROW_ON_ERROR);
if (!$app->environment('testing') || !in_array($config['host'], ['127.0.0.1','localhost','::1'], true)
    || !preg_match('/^natija_academic_test_[a-f0-9]{16}$/D', $config['database'])) { exit(3); }
config(['database.connections.academic_testing' => $config]);
Illuminate\Support\Facades\DB::setDefaultConnection('academic_testing');
Illuminate\Support\Facades\DB::statement('SET SESSION innodb_lock_wait_timeout=5');
echo "READY\n"; fflush(STDOUT);
try {
    app(App\Services\Staff\StaffAccounts::class)->status((int)$argv[1], 1, (int)$argv[2], 'Disabled');
    echo 'UPDATED';
} catch (Illuminate\Auth\Access\AuthorizationException $error) {
    echo 'DENIED:403';
} catch (Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $error) {
    echo 'DENIED:'.$error->getStatusCode();
} catch (Throwable $error) {
    echo 'ERROR:'.get_class($error); exit(2);
}
PHP;
        $script = tempnam(sys_get_temp_dir(), 'natija-auth-');
        file_put_contents($script, str_replace('__ROOT__', $root, $source));
        $process = null;
        $pipes = [];
        try {
            DB::beginTransaction();
            DB::table('school_profile')->where('id', 1)->lockForUpdate()->first();
            $environment = array_merge(getenv(), ['APP_ENV' => 'testing', 'NATIJA_CHILD_DB' => json_encode(DB::connection()->getConfig())]);
            $process = proc_open([PHP_BINARY, $script, (string) $second->id, (string) $first->id],
                [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes, base_path(), $environment);
            $this->assertIsResource($process);
            fclose($pipes[0]);
            stream_set_timeout($pipes[1], 10);
            $this->assertSame('READY', trim(fgets($pipes[1]) ?: ''));
            $this->assertTrue(proc_get_status($process)['running']);
            app(StaffAccounts::class)->status($first->id, 1, $second->id, 'Disabled');
            DB::commit();
            $result = stream_get_contents($pipes[1]);
            $this->assertSame('DENIED:403', trim($result));
            $this->assertSame('Active', $first->fresh()->status);
            $this->assertSame('Disabled', $second->fresh()->status);
            $this->assertSame(1, User::where('role', 'Admin')->where('status', 'Active')->count());
            $this->assertSame(1, DB::table('audit_events')->count());
        } finally {
            while (DB::transactionLevel() > 0) {
                DB::rollBack();
            }
            if (is_resource($process)) {
                if (proc_get_status($process)['running']) {
                    proc_terminate($process);
                }
                foreach ($pipes as $pipe) {
                    if (is_resource($pipe)) {
                        fclose($pipe);
                    }
                }
                proc_close($process);
            }
            if (is_file($script)) {
                unlink($script);
            }
        }
    }
}
