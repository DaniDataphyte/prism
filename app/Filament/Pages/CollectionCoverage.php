<?php

namespace App\Filament\Pages;

use App\Filament\Actions\EditProjectSchedule;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;

class CollectionCoverage extends Page
{
    protected static ?string $title = 'Schedule & coverage';

    protected static ?int $navigationSort = 4;

    protected string $view = 'filament.pages.collection-coverage';

    protected function getHeaderActions(): array
    {
        return [
            EditProjectSchedule::make(),
        ];
    }

    public function retryArchive(int $sourceId): void
    {
        DB::transaction(function () use ($sourceId) {
            $source = Filament::getTenant()->sources()->whereKey($sourceId)->lockForUpdate()->firstOrFail();
            $progress = $source->archive_progress;
            if (($progress['status'] ?? null) === 'blocked') {
                $source->update(['archive_progress' => array_merge($progress, ['status' => 'pending', 'error' => null])]);
            }
        });
    }
}
