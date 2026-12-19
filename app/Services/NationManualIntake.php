<?php

namespace App\Services;

use App\Models\Entry;
use App\Models\Project;
use App\Models\Source;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class NationManualIntake
{
    public static function available(Project $project, Source $source): bool
    {
        return $project->slug === 'security-observatory'
            && $source->project_id === $project->id
            && $source->slug === 'the-nation';
    }

    public const ARTICLE_URL = '~^https://(?:www\.)?thenationonlineng\.net/[^/?#\s][^\s]*$~i';

    public function submit(Project $project, Source $source, User $editor, array $data): Entry
    {
        abort_unless(self::available($project, $source) && $editor->allowsProject($project, 'sources'), 403);
        $raw = Validator::make($data, [
            'source_url' => ['required', 'url:https', 'max:2048', 'regex:'.self::ARTICLE_URL],
            'title' => 'required|string|max:255',
            'published_at' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$project->starts_on->toDateString(), 'before_or_equal:today'],
            'summary' => 'required|string|max:2000',
        ])->validate();

        $parts = parse_url($raw['source_url']);
        $query = array_filter(explode('&', $parts['query'] ?? ''), function ($pair) {
            $key = strtolower(urldecode(explode('=', $pair, 2)[0]));

            return $key !== '' && ! str_starts_with($key, 'utm_') && ! in_array($key, ['fbclid', 'gclid'], true);
        });
        sort($query, SORT_STRING);
        $article = 'https://thenationonlineng.net'.$parts['path'];
        $suffix = $query ? '?'.implode('&', $query) : '';
        $raw['source_url'] = $article.$suffix;

        return DB::transaction(function () use ($project, $source, $editor, $raw, $article, $suffix) {
            Project::whereKey($project->id)->lockForUpdate()->firstOrFail();
            $otherPath = str_ends_with($article, '/') ? rtrim($article, '/') : $article.'/';
            $urls = [$raw['source_url'], $otherPath.$suffix];
            $aliases = array_merge($urls, array_map(fn ($url) => str_replace('https://thenation', 'https://www.thenation', $url), $urls));
            $hashes = array_map(fn ($url) => hash('sha256', $url), $aliases);
            $existing = $project->entries()->whereIn('url_hash', $hashes)->first();
            if ($existing) {
                return $existing;
            }
            $entry = $project->entries()->create([
                'source_id' => $source->id, 'url_hash' => $hashes[0], 'source_url' => $raw['source_url'],
                'content_hash' => hash('sha256', json_encode($raw, JSON_THROW_ON_ERROR)),
                'title' => $raw['title'], 'article_published_at' => $raw['published_at'], 'collected_at' => now(),
                'config_version' => $project->config_version, 'raw_payload' => $raw, 'working_payload' => $raw,
                'status' => 'pending',
            ]);
            $entry->events()->create(['action' => 'manual_intake', 'user_id' => $editor->id, 'snapshot' => $raw]);
            $source->events()->create(['action' => 'manual_intake', 'user_id' => $editor->id, 'snapshot' => ['entry_id' => $entry->id]]);

            return $entry;
        });
    }
}
