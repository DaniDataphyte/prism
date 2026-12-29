<?php

namespace App\Filament\Actions;

use App\Services\EditorialAi;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;

class EditProjectAi
{
    public static function make(): Action
    {
        $project = Filament::getTenant();

        return Action::make('aiSettings')->label('Project AI settings')
            ->authorize(fn () => auth()->user()->canCertifySources() && auth()->user()->canAccessTenant($project))
            ->fillForm(fn () => EditorialAi::settings($project))
            ->schema([
                Textarea::make('instructions')->label('Editorial instructions')->rows(5)->maxLength(10000),
                Textarea::make('examples')->label('Approved writing examples')->rows(4)->maxLength(10000),
            ])->action(fn (array $data) => $project->update(['ai_settings' => $data]));
    }
}
