<?php

namespace App\Http\Middleware;

use App\Models\NedoSubmission;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;

class NedoWorkspaceRoutes
{
    public function handle(Request $request, Closure $next)
    {
        if (Filament::getTenant()?->slug === NedoSubmission::PROJECT) {
            abort_unless($request->routeIs('filament.project.pages.dashboard', 'filament.project.pages.observer-inbox', 'filament.project.pages.nedo-posts', 'filament.project.pages.buffer-deliveries'), 404);
        }

        return $next($request);
    }
}
