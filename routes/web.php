<?php

use App\Models\Project;
use App\Services\PublishedEntries;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/admin');
Route::get('/exports/{project:slug}', function (Project $project, PublishedEntries $published) {
    abort_unless(auth()->user()->allowsProject($project, 'export'), 403);

    abort_if(auth()->user()->role === 'supervisor' && request()->query('scope') === 'all', 403);

    return $published->csv($project, request()->query('scope') === 'all');
})->middleware('auth')->name('projects.export');
