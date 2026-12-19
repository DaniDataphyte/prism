<?php

namespace App\Services;

use App\Models\CollectionRun;
use App\Models\Project;
use App\Models\Source;
use Illuminate\Support\Carbon;

class DailyCollection
{
    public const ZONE = 'Africa/Lagos';

    public static function scope(Project $project): string
    {
        return hash('sha256', implode('|', [$project->config_version, $project->starts_on, $project->coverage_ends_at]));
    }

    public static function pages(Source $source, string $day): array
    {
        $config = $source->configuration;
        if (isset($config['archive_days'][$day])) {
            return $config['archive_days'][$day]['pages'];
        }
        $path = '/'.str_replace('-', '/', $day).'/';

        return array_values(array_filter($config['archive_urls'] ?? [], fn ($url) => str_contains(rtrim(parse_url($url, PHP_URL_PATH) ?? '', '/').'/', $path)));
    }

    // The caller holds the project row lock. Advance one calendar day at a time.
    public static function planHistory(Project $project): void
    {
        $scope = self::scope($project);
        $runs = $project->runs()->where('daily_scope', $scope)->where('kind', 'day_archive');
        // One delayed retry cycle after ordinary queue retries. Preserve the checkpoint.
        $retry = (clone $runs)->whereIn('status', ['blocked', 'failed'])->where('finished_at', '<=', now()->subHour())->whereNull('checkpoint->retried')->oldest('id')->first();
        if ($retry && self::gap($retry->source, $retry->target_day) === null) {
            $retry->update(['status' => 'waiting', 'finished_at' => null, 'checkpoint' => array_merge(['page' => 0], $retry->checkpoint ?? [], ['retried' => true])]);
        }
        if ((clone $runs)->whereIn('status', ['waiting', 'queued', 'running'])->exists()) {
            return;
        }
        $previous = $runs->max('target_day');
        $day = $previous ? Carbon::parse($previous, self::ZONE)->addDay() : $project->starts_on->copy()->timezone(self::ZONE);
        $day = $day->toDateString();
        if ($day >= now(self::ZONE)->toDateString() || ($project->coverage_ends_at && $day > $project->coverage_ends_at->copy()->timezone(self::ZONE)->toDateString())) {
            return;
        }
        foreach ($project->sources as $source) {
            $reason = self::gap($source, $day);
            $project->runs()->create([
                'source_id' => $source->id, 'config_version' => $project->config_version, 'daily_scope' => $scope, 'target_day' => $day,
                'kind' => 'day_archive', 'status' => $reason ? 'gap' : 'waiting', 'error' => $reason, 'finished_at' => $reason ? now() : null,
            ]);
        }
    }

    public static function gap(Source $source, string $day): ?string
    {
        if (! $source->is_enabled || $source->paused_by_editor) {
            return 'Source disabled or paused';
        }

        return self::pages($source, $day) ? null : 'No verified archive listing for this day';
    }

    public static function configure(Source $source, CollectionRun $run): void
    {
        $config = $source->configuration;
        $config['target_day'] = $run->target_day;
        if ($run->kind === 'day_archive') {
            $config['archive_urls'] = self::pages($source, $run->target_day);
            $task = $run->checkpoint ?? ['page' => 0];
            $listing = $config['archive_urls'][$task['page']];
            if (empty($task['remaining'])) {
                $task['remaining'] = cache()->get(self::listingKey($run, $listing));
            }
            $config['archive_task'] = $task;
        }
        $source->configuration = $config;
    }

    private static function listingKey(CollectionRun $run, string $url): string
    {
        return 'daily-archive:'.hash('sha256', $run->daily_scope.'|'.$run->source_id.'|'.$url);
    }

    public static function saveBatch(CollectionRun $run, Source $source, array $result, array $counts, ?string $error): void
    {
        $pages = self::pages($source, $run->target_day);
        $index = $run->checkpoint['page'] ?? 0;
        if (! empty($result['listing_candidates'])) {
            cache()->put(self::listingKey($run, $pages[$index]), $result['listing_candidates'], now()->addWeek());
        }
        $remaining = $result['remaining'];
        $index += empty($remaining) ? 1 : 0;
        $finished = $index >= count($pages);
        $verified = $source->configuration['archive_days'][$run->target_day]['exhaustive'] ?? false;
        $status = $error ? 'blocked' : ($finished ? ($verified ? 'completed' : 'partial') : 'waiting');
        foreach ($counts as $field => $value) {
            $run->$field += $value;
        }
        $run->update(['checkpoint' => array_merge($run->checkpoint ?? [], ['page' => $index, 'remaining' => $remaining ?: null, 'listings' => $pages]),
            'status' => $status, 'finished_at' => $status === 'waiting' ? null : now(),
            'error' => $error ?? ($status === 'partial' ? 'Configured listings traversed; full day coverage unverified' : null)]);
    }
}
