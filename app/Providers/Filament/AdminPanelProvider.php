<?php

namespace App\Providers\Filament;

use App\Filament\Access\ManageRoles;
use App\Filament\Access\ManageUsers;
use App\Filament\Access\PlatformAi;
use App\Filament\Access\SetPassword;
use App\Filament\Access\SourceLibraryPage;
use App\Filament\Resources\Projects\ProjectResource;
use Filament\Actions\Action;
use Filament\FontProviders\LocalFontProvider;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $this->basePanel($panel)
            ->default()
            ->id('admin')
            ->path('admin')
            ->passwordReset(resetAction: SetPassword::class)
            ->topNavigation()
            ->sidebarCollapsibleOnDesktop(false)
            ->maxContentWidth('6xl')
            ->resources([ProjectResource::class])
            ->pages([ManageUsers::class, ManageRoles::class, SourceLibraryPage::class, PlatformAi::class])
            ->homeUrl(fn () => ProjectResource::getUrl(panel: 'admin'));
    }

    protected function basePanel(Panel $panel): Panel
    {
        return $panel
            ->brandName('PRISM')
            ->font('Nunito Sans Variable', url: asset('fonts/nunito-sans/font.css'), provider: LocalFontProvider::class)
            ->brandLogo(fn () => view('filament.partials.logo'))
            ->favicon(asset('favicon.svg'))
            ->maxContentWidth('full')
            ->sidebarCollapsibleOnDesktop()
            ->sidebarWidth('15rem')
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->login()
            ->userMenuItems([
                Action::make('manageUsers')->label('Users & roles')->icon('heroicon-o-users')
                    ->visible(fn () => ManageUsers::canAccess())->url(fn () => ManageUsers::getUrl(panel: 'admin', tenant: null)),
            ])
            ->colors([
                'primary' => [400 => '#4fa6de', 600 => '#3170a9', 700 => '#336b82'] + Color::hex('#3170a9'),
                'info' => [400 => '#4fa6de', 600 => '#3170a9'] + Color::hex('#4fa6de'),
                'success' => [600 => '#336b82'] + Color::hex('#336b82'),
                'danger' => [600 => '#b52408'] + Color::hex('#b52408'),
                'gray' => [800 => '#262626'] + Color::Neutral,
            ])
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
