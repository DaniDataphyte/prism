<?php

namespace App\Filament\Resources\SourceRequests\Pages;

use App\Filament\Resources\SourceRequests\SourceRequestResource;
use App\Filament\Resources\Sources\SourceResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;

class ListSourceRequests extends ListRecords
{
    protected static string $resource = SourceRequestResource::class;

    public function getSubheading(): ?string
    {
        return 'Track suggested sources, corrections, and problems submitted for developer review.';
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('sources')->label('Back to sources')->color('gray')->url(fn () => SourceResource::getUrl())];
    }
}
