<?php

use App\Http\Controllers\PublishedEntryController;
use App\Http\Middleware\ProjectApiToken;
use Illuminate\Support\Facades\Route;

Route::middleware([ProjectApiToken::class, 'throttle:60,1'])->prefix('v1/projects/{project:slug}')->group(function () {
    Route::get('entries', [PublishedEntryController::class, 'index']);
    Route::get('entries.csv', [PublishedEntryController::class, 'export']);
});
