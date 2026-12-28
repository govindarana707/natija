<?php

use App\Models\SchoolProfile;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Staff\StaffAccounts;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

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
        $actor = User::where('role', 'Admin')->where('status', 'Active')->sole();
        SchoolProfile::whereKey(1)->lockForUpdate()->firstOrFail();
        $rows = [];
        foreach (['sushila.sharma', 'ramesh.thapa', 'anil.karki', 'sunita.bhandari', 'prakash.adhikari'] as $username) {
            $t = Teacher::where('email', $username.'@example.test')->sole();
            if ($t->user_id) {
                $u = $t->user;
                if ($u->username !== $username) {
                    throw new RuntimeException('Existing linked account differs');
                }

                continue;
            } $issued = app(StaffAccounts::class)->provision($actor->id, $actor->auth_version, ['role' => 'Teacher', 'teacher_id' => $t->id, 'username' => $username, 'email' => $t->email]);
            $rows[] = ['username' => $username, 'password' => $issued->takePassword(), 'expires_at' => $issued->user->temporary_password_expires_at->toISOString()];
        }if ($rows) {
            $command = '& { '.file_get_contents(__DIR__.'/protect-local-staff-credentials.ps1').' } '."'".str_replace("'", "''", $vault)."'";
            $process = new Process(['pwsh', '-NoProfile', '-NonInteractive', '-Command', $command]);
            $process->setInput(json_encode($rows, JSON_THROW_ON_ERROR));
            $process->setTimeout(90);
            $process->run();
            foreach ($rows as &$row) {
                $row['password'] = null;
            }unset($row,$rows);
            if (! $process->isSuccessful()) {
                throw new RuntimeException('Private credential delivery failed; provisioning rolled back');
            }
        }
    }, 3);
    echo 'Teacher accounts ready; encrypted owner-bound credentials: '.$vault.PHP_EOL;

} catch (Throwable $error) {
    $reason = get_class($error) === RuntimeException::class ? $error->getMessage() : 'Domain operation rejected; no bypass attempted';
    fwrite(STDERR, json_encode(['stopped' => get_class($error), 'reason' => $reason], JSON_THROW_ON_ERROR).PHP_EOL);
    exit(1);
}
