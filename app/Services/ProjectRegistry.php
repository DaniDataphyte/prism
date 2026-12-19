<?php

namespace App\Services;

use App\Models\Project;
use Illuminate\Support\Facades\DB;

class ProjectRegistry
{
    public function sync(array $definition): Project
    {
        app(DefinitionValidator::class)->validate($definition);

        return DB::transaction(function () use ($definition) {
            $version = hash('sha256', json_encode($definition, JSON_THROW_ON_ERROR));
            $project = Project::where('slug', $definition['slug'])->lockForUpdate()->first();
            if ($project?->config_version === $version && $project->field_schema !== null) {
                return $project;
            }
            $start = $definition['starts_on'];
            if ($project) {
                $previous = DB::table('project_definitions')->where('project_id', $project->id)->where('version', $project->config_version)->value('definition');
                if ($previous && json_decode($previous, true)['starts_on'].' 00:00:00' !== $project->starts_on->toDateTimeString()) {
                    $start = $project->starts_on->toDateTimeString();
                }
            }
            $project = Project::updateOrCreate(['slug' => $definition['slug']], collect($definition)->only(['name', 'description', 'topics'])->all() + [
                'starts_on' => $start,
                'field_schema' => $definition['fields'],
                'fields' => array_values(array_map(fn ($field) => $field['key'], array_filter($definition['fields'], fn ($field) => $field['export'] ?? true))),
                'config_version' => $version,
            ]);
            foreach ($definition['sources'] as $source) {
                $addresses = array_filter(array_merge([$source['url'], $source['feed_url'] ?? null], $source['listing_urls'] ?? [], $source['archive_urls'] ?? [], ...array_column($source['archive_days'] ?? [], 'pages')));
                $configuration = [
                    'adapter' => $source['adapter'] ?? 'rss', 'url' => $source['url'], 'feed_url' => $source['feed_url'] ?? null,
                    'allowed_hosts' => array_values(array_unique(array_map(fn ($url) => parse_url($url, PHP_URL_HOST), $addresses))),
                    'keywords' => $definition['keywords'], 'starts_on' => $definition['starts_on'],
                ] + collect($source)->only(['body_selectors', 'field_selectors', 'fallbacks', 'archive_urls', 'archive_days', 'listing_urls', 'link_selector', 'article_url_pattern', 'min_feed_body_chars', 'asset_hosts'])->all();
                $existing = $project->sources()->where('slug', $source['slug'])->first();
                if ($existing && $existing->configuration != $configuration) {
                    $existing->update(['archive_progress' => null, 'is_enabled' => false, 'health' => 'untested', 'last_checked_at' => null, 'last_error' => null, 'last_method' => null, 'last_diagnostics' => null]);
                }
                $project->sources()->updateOrCreate(['slug' => $source['slug']], ['name' => $source['name'], 'url' => $source['url'], 'configuration' => $configuration]);
            }
            // Definition updates never delete DB sources, entries, reviews or editor overrides.
            $project->sources()->whereNotIn('slug', array_column($definition['sources'], 'slug'))->update(['is_enabled' => false]);
            DB::table('project_definitions')->insertOrIgnore(['project_id' => $project->id, 'version' => $version, 'definition' => json_encode($definition, JSON_THROW_ON_ERROR), 'applied_at' => now()]);

            return $project;
        });
    }
}
