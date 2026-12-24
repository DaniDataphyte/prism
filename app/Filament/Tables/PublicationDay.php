<?php

namespace App\Filament\Tables;

use App\Models\Entry;
use App\Services\DailyCollection;
use Filament\Tables\Grouping\Group;
use Illuminate\Database\Eloquent\Builder;

class PublicationDay
{
    public static function group(): Group
    {
        return Group::make('article_published_at')
            ->label('Publication day (Lagos)')
            ->getKeyFromRecordUsing(fn (Entry $record) => $record->article_published_at?->timezone(DailyCollection::ZONE)->toDateString() ?? 'undated')
            ->getTitleFromRecordUsing(fn (Entry $record) => $record->article_published_at?->timezone(DailyCollection::ZONE)->format('j F Y') ?? 'Unknown date')
            ->orderQueryUsing(function (Builder $query, string $direction) {
                // The database stores UTC and Lagos uses UTC+1 throughout the monitoring period.
                $order = $direction === 'asc' ? 'ASC' : 'DESC';

                return $query->orderByRaw("DATE(DATE_ADD(entries.article_published_at, INTERVAL 1 HOUR)) {$order}");
            });
    }
}
