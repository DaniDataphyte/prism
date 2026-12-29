<?php

namespace App\Jobs;

use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use RuntimeException;

class AssessObservatoryBatch implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 90;

    public function handle(): void
    {
        if (! config('editorial_ai.observatory_enabled') || ! Cache::add('observatory:assessment:pace', true, now()->addMinutes(5))) {
            return;
        }

        if (Artisan::call('prism:assess-observatory', ['--limit' => 2]) !== 0) {
            throw new RuntimeException(trim(Artisan::output()));
        }
    }
}
