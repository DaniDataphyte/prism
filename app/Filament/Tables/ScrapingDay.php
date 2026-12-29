<?php

namespace App\Filament\Tables;

use App\Models\Entry;
use App\Services\DailyCollection;
use Filament\Tables\Grouping\Group;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class ScrapingDay
{
    public static function group(): Group
    {
        return Group::make('scraping_day')
            ->label('Scraping day (Lagos)')
            ->getKeyFromRecordUsing(fn (Entry $record) => $record->scraping_day ?? 'undated')
            ->getTitleFromRecordUsing(fn (Entry $record) => $record->scraping_day
                ? Carbon::parse($record->scraping_day, DailyCollection::ZONE)->format('j F Y')
                : 'Unknown day')
            ->orderQueryUsing(function (Builder $query, string $direction) {
                if ($query->getQuery()->columns === null) {
                    $query->select('entries.*');
                }

                // Older entries can predate targeted runs. Use their Lagos publication day.
                return $query->selectRaw('COALESCE(
                    (SELECT target_day FROM collection_runs WHERE collection_runs.id = entries.collection_run_id),
                    DATE(DATE_ADD(entries.article_published_at, INTERVAL 1 HOUR))
                ) AS scraping_day')->orderBy('scraping_day', $direction);
            });
    }
}
