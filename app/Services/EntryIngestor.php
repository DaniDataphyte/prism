<?php

namespace App\Services;

use App\Models\CollectionRun;
use App\Models\Entry;
use App\Models\Project;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class EntryIngestor
{
    public function ingest(CollectionRun $run, array $payload): string
    {
        Validator::make($payload, ['source_url' => 'required|url:http,https|max:2048', 'title' => 'required|string|max:255', 'body' => 'nullable|string|max:500000', 'summary' => 'nullable|string|max:10000', 'published_at' => 'required|date', 'author' => 'nullable|string|max:255'])->validate();
        $host = strtolower(parse_url($payload['source_url'], PHP_URL_HOST) ?? '');
        if (! in_array($host, $run->source->configuration['allowed_hosts'], true)) {
            throw ValidationException::withMessages(['source_url' => 'Article host is outside this source configuration.']);
        }
        $published = Carbon::parse($payload['published_at']);
        if ($published->lt($run->project->starts_on) || ($run->project->coverage_ends_at && $published->gt($run->project->coverage_ends_at))) {
            return 'skipped';
        }
        // Only known scrape fields cross the worker boundary. Editorial labels require review.
        $mapped = $payload;
        $defaults = [];
        foreach ($run->project->field_schema ?? [] as $field) {
            if (isset($field['map_from'], $payload[$field['map_from']])) {
                $mapped[$field['key']] = $payload[$field['map_from']];
            }
            if (isset($field['default'])) {
                $defaults[$field['key']] = $field['default'];
            }
        }
        $raw = app(ProjectFields::class)->validate($run->project, $mapped, scrapedOnly: true);
        $raw['source_url'] = $payload['source_url'];
        if (collect($run->project->field_schema)->contains(fn ($field) => $field['key'] === 'topics' && ($field['options_from'] ?? null) === 'topics')) {
            $raw['topics'] = [];
        }
        $hash = hash('sha256', json_encode($raw, JSON_THROW_ON_ERROR));
        $urlHash = hash('sha256', $raw['source_url']);

        return DB::transaction(function () use ($run, $raw, $hash, $urlHash, $defaults) {
            // Serialize imports per project, including concurrent first sightings.
            Project::whereKey($run->project_id)->lockForUpdate()->firstOrFail();
            $entry = Entry::where('project_id', $run->project_id)->where('url_hash', $urlHash)->lockForUpdate()->first();
            if ($entry && $entry->content_hash === $hash) {
                return 'unchanged';
            }
            $election = $run->project->slug === 'election-issues-2027';
            $suggestions = $election ? app(ElectionDraft::class)->suggestions($raw) : [];
            $working = array_replace($raw, $suggestions);
            foreach ($defaults as $key => $value) {
                $working[$key] ??= $value;
            }
            if ($entry) {
                // Keep editorial corrections when the corresponding source field changes.
                $previousSuggestions = $election
                    ? app(ElectionDraft::class)->suggestions($entry->raw_payload)
                    : ($entry->incident_assessment['suggestions'] ?? []);
                $previousDraft = array_replace($entry->raw_payload, $previousSuggestions);
                foreach ($defaults as $key => $value) {
                    $previousDraft[$key] ??= $value;
                }
                foreach ($entry->working_payload as $key => $value) {
                    if ($value !== ($previousDraft[$key] ?? null) || ($entry->reviewed_by && array_key_exists($key, $previousSuggestions))) {
                        $working[$key] = $value;
                    }
                }
                $entry->events()->create(['action' => 'source_updated', 'snapshot' => ['raw' => $entry->raw_payload, 'working' => $entry->working_payload], 'notes' => 'Previous extraction retained before re-collection.']);
            }
            $attributes = ['source_id' => $run->source_id, 'collection_run_id' => $run->id, 'source_url' => $raw['source_url'], 'content_hash' => $hash, 'config_version' => $run->config_version, 'title' => $working['title'], 'article_published_at' => $raw['published_at'], 'collected_at' => now(), 'raw_payload' => $raw, 'working_payload' => $working, 'status' => $entry?->primary_entry_id && ($run->project->reporting['unit'] ?? 'article') !== 'article' ? 'supporting' : 'pending', 'lock_version' => ($entry?->lock_version ?? 0) + 1];
            if ($entry) {
                $entry->update($attributes);
            } else {
                Entry::create($attributes + ['project_id' => $run->project_id, 'url_hash' => $urlHash]);
            }

            return 'collected';
        });
    }
}
