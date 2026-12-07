<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Funding Hub: WhatsApp reminder 7 days before a tracked programme closes (S2-D1).
Schedule::command('funding:deadline-alerts')->dailyAt('08:00')->timezone('Africa/Johannesburg')->withoutOverlapping();
