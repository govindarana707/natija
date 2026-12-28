<?php

use App\Models\ResultAccessGrant;
use App\Services\Spreadsheets\ImportCleanup;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('results:cleanup-grants', function () {
    $count = ResultAccessGrant::where('expires_at', '<=', now('UTC')->format('Y-m-d H:i:s.u'))->delete();
    $this->info('Expired result grants removed: '.$count);
})->purpose('Remove expired ephemeral result access grants');

Schedule::command('results:cleanup-grants')->hourly()->timezone('UTC')->withoutOverlapping(15);

Artisan::command('marks:cleanup-imports', function () {
    $this->info('Private imports cleaned: '.app(ImportCleanup::class)->run());
})->purpose('Expire and remove private import artifacts within 24 hours');
Schedule::command('marks:cleanup-imports')->hourly()->timezone('UTC')->withoutOverlapping(15);
