<?php

use App\Jobs\EmailMarksSheet;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// File locks, so the scheduler works before the database (and its cache table) exists on a fresh server.
Schedule::useCache('file');

Schedule::command('posts:prune-images')->daily()->withoutOverlapping();
Schedule::command('notifications:prune')->daily()->withoutOverlapping();
Schedule::command('views:prune')->daily()->withoutOverlapping();

// Finishes installing a newly uploaded release (does nothing when there is no new RELEASE file).
Schedule::command('site:deploy')->everyMinute()->withoutOverlapping()->appendOutputTo(storage_path('logs/deploy.log'));

// Marks sheets emailed to a whole class: 10 a minute, within what a shared host's mail server accepts.
Schedule::command('queue:work database --queue='.EmailMarksSheet::QUEUE.' --stop-when-empty --max-jobs=10 --max-time=50')
    ->everyMinute()->withoutOverlapping(10);
