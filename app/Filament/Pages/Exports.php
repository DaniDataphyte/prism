<?php

namespace App\Filament\Pages;

use Filament\Facades\Filament;
use Filament\Pages\Page;

class Exports extends Page
{
    protected static ?string $title = 'Exports';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrow-down-tray';

    protected static ?int $navigationSort = 5;

    protected string $view = 'filament.pages.exports';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('project-export') ?? false;
    }

    public function getSubheading(): ?string
    {
        return 'Data from '.Filament::getTenant()->name;
    }
}
