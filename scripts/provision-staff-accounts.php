<?php

use App\Models\SchoolProfile;
use App\Models\Teacher;
use App\Models\User;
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
    if (! $app->environment('local') || config('database.default') !== 'mysql' || config('database.connections.mysql.database') !== 'natija' || ! in_array(config('database.connections.mysql.host'), ['127.0.0.1', 'localhost', '::1'], true)) {
        throw new RuntimeException('Local target required');
    }
    $vault = getenv('LOCALAPPDATA').'/NATIJA/StaffCredentials/teacher-credentials.json';
    DB::transaction(function () use ($vault) {
        User::where('role', 'Admin')->where('status', 'Active')->sole();
        SchoolProfile::whereKey(1)->lockForUpdate()->firstOrFail();
        foreach (['sushila.sharma', 'ramesh.thapa', 'anil.karki', 'sunita.bhandari', 'prakash.adhikari'] as $username) {
            $teacher = Teacher::where('profile_email', $username.'@example.test')->sole();
            if ($teacher->user?->username !== $username) {
                throw new RuntimeException('Existing combined account differs; use authorized Teacher registration/reset.');
            }
        }
        if (! is_file($vault)) {
            throw new RuntimeException('Protected credential delivery file is missing; no credentials were reset.');
        }
    }, 3);
    echo 'Teacher accounts ready; encrypted owner-bound credentials: '.$vault.PHP_EOL;

} catch (Throwable $error) {
    $reason = get_class($error) === RuntimeException::class ? $error->getMessage() : 'Domain operation rejected; no bypass attempted';
    fwrite(STDERR, json_encode(['stopped' => get_class($error), 'reason' => $reason], JSON_THROW_ON_ERROR).PHP_EOL);
    exit(1);
}
