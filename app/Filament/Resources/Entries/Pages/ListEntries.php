<?php

namespace App\Filament\Resources\Entries\Pages;

use App\Filament\Resources\Entries\EntryResource;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListEntries extends ListRecords
{
    protected static string $resource = EntryResource::class;

    public function getTabs(): array
    {
        return ['pending' => Tab::make('Awaiting review')->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'pending')), 'all' => Tab::make('All entries'), 'approved' => Tab::make('Approved')->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'approved')), 'rejected' => Tab::make('Rejected')->modifyQueryUsing(fn (Builder $query) => $query->where('status', 'rejected'))];
    }
}
