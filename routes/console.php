<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Storage;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('job-alerts:send')->dailyAt('08:00')->withoutOverlapping();

Schedule::call(function (): void {
    $disk = Storage::disk('local');
    $cutoff = now()->subDays(30)->getTimestamp();

    foreach ($disk->files('tts') as $file) {
        if (str_ends_with($file, '.wav') && $disk->lastModified($file) < $cutoff) {
            $disk->delete($file);
        }
    }
})->name('tts-cache:prune')->dailyAt('03:00')->withoutOverlapping();
