<?php

use App\Services\CollectionDispatcher;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(fn () => app(CollectionDispatcher::class)->tick())->name('prism:schedule')->everyMinute()->withoutOverlapping();

Schedule::command('nedo:deliver')->everyMinute()->withoutOverlapping()->runInBackground();

Schedule::command('prism:import-nedo --due')->everyMinute()->withoutOverlapping(60)->runInBackground();
Schedule::command('prism:assess-observatory')->everyMinute()->when(fn () => config('editorial_ai.observatory_enabled'))->withoutOverlapping(15)->runInBackground();
