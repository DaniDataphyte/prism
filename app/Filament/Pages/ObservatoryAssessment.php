<?php

namespace App\Filament\Pages;

use App\Filament\Actions\EditProjectAi;
use App\Models\PlatformAiSetting;
use App\Services\EditorialAi;
use Filament\Facades\Filament;
use Filament\Pages\Page;

class ObservatoryAssessment extends Page
{
    protected static ?string $title = 'AI & assessment';

    protected static ?string $slug = 'ai-assessment';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-check';

    protected static ?int $navigationSort = 7;

    protected string $view = 'filament.pages.observatory-assessment';

    public static function canAccess(): bool
    {
        $project = Filament::getTenant();

        return $project?->slug === 'security-observatory' && auth()->user()?->canAccessTenant($project);
    }

    protected function getHeaderActions(): array
    {
        return [EditProjectAi::make()];
    }

    protected function getViewData(): array
    {
        $guidance = EditorialAi::settings(Filament::getTenant()->fresh());

        return ['active' => config('editorial_ai.observatory_enabled') && PlatformAiSetting::active(), 'latest' => Filament::getTenant()->entries()->whereNotNull('ai_assessment')->max('ai_assessment->assessed_at'), 'guidance' => $guidance, 'version' => substr(hash('sha256', json_encode($guidance, JSON_THROW_ON_ERROR)), 0, 12)];
    }
}
