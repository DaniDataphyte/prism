<?php

use App\Http\Controllers\NedoPostController;
use App\Http\Controllers\PublishedEntryController;
use App\Http\Middleware\ProjectApiToken;
use Illuminate\Support\Facades\Route;

Route::middleware([ProjectApiToken::class, 'throttle:60,1'])->prefix('v1/projects/{project:slug}')->group(function () {
    Route::get('entries', [PublishedEntryController::class, 'index']);
    Route::get('entries.csv', [PublishedEntryController::class, 'export']);
});

Route::middleware('throttle:120,1')->prefix('v1/nedo/posts')->controller(NedoPostController::class)->group(function () {
    Route::get('/', 'index')->name('nedo.posts');
    Route::get('/{id}', 'show')->whereNumber('id');
    Route::get('/{id}/card.png', 'card')->whereNumber('id')->name('nedo.card');
});
