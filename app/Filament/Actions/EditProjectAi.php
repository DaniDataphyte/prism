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

        $observatory = $project->slug === 'security-observatory';

        return Action::make('aiSettings')->label($observatory ? 'Edit guidance' : 'Project AI settings')
            ->authorize(fn () => auth()->user()->canCertifySources() && auth()->user()->canAccessTenant($project))
            ->fillForm(fn () => EditorialAi::settings($project))
            ->schema([
                Textarea::make('context')->label('Project context')->visible($observatory)->required($observatory)->rows(3)->maxLength(10000),
                Textarea::make('instructions')->label($observatory ? 'Assessment instructions' : 'Editorial instructions')->required($observatory)->rows(5)->maxLength(10000),
                Textarea::make('examples')->label($observatory ? 'Worked examples' : 'Approved writing examples')->required($observatory)->rows(4)->maxLength(10000),
            ])->action(fn (array $data) => $project->update(['ai_settings' => $data]));
    }
}
