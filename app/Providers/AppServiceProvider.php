<?php

namespace App\Providers;

use App\Models\ProjectRole;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        foreach (array_keys(ProjectRole::PERMISSIONS) as $permission) {
            Gate::define('project-'.$permission, fn (User $user) => $user->allowsProject(Filament::getTenant(), $permission));
        }
        FilamentTimezone::set(config('prism.display_timezone'));
    }
}
