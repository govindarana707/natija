<?php

use App\Models\ResultAccessGrant;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('results:cleanup-grants', function () {
    $count = ResultAccessGrant::where('expires_at', '<=', now())->delete();
    $this->info('Expired result grants removed: '.$count);
})->purpose('Remove expired ephemeral result access grants');

Schedule::command('results:cleanup-grants')->hourly()->withoutOverlapping();
