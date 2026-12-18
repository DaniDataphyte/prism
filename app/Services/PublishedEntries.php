<?php

namespace App\Services;

use App\Models\Entry;
use App\Models\Project;
use Illuminate\Database\Eloquent\Builder;

class PublishedEntries
{
    public function query(Project $project, bool $all = false): Builder
    {
        return Entry::where('project_id', $project->id)->when(! $all, fn ($query) => $query->whereNotNull('published_payload'))->when($all, fn ($query) => $query->with('source'))->orderBy('id');
    }

    public function serialize(Entry $entry, bool $all = false): array
    {
        return [
            'id' => $entry->id,
            'review_status' => $entry->status,
            'publication_status' => $entry->published_payload === null ? 'unpublished' : 'published',
            'approved_at' => $entry->published_at?->toIso8601String(),
            'data' => $all
                ? ['outlet' => $entry->source->name, 'source_url' => $entry->source_url] + $entry->working_payload
                : $entry->published_payload,
        ];
    }

    public function csv(Project $project, bool $all = false)
    {
        $fields = array_values(array_unique(array_merge(['id', 'outlet', 'source_url'], $project->fields, ['approved_at', 'review_status', 'publication_status'])));

        return response()->streamDownload(function () use ($project, $fields, $all) {
            $stream = fopen('php://output', 'w');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, $fields, ',', '"', '');
            foreach ($this->query($project, $all)->lazyById(200) as $entry) {
                $record = $this->serialize($entry, $all);
                $values = array_diff_key($record, ['data' => true]) + $record['data'];
                $row = array_map(function ($field) use ($values) {
                    $value = $values[$field] ?? '';
                    if (is_array($value)) {
                        $value = implode('; ', $value);
                    }
                    $value = is_bool($value) ? ($value ? 'true' : 'false') : (string) $value;
                    // Prevent imported cells from executing spreadsheet formulas.
                    if (preg_match('/^[\s\x00-\x1F]*[=+@-]/u', $value)) {
                        $value = "'".$value;
                    }

                    return $value;
                }, $fields);
                fputcsv($stream, $row, ',', '"', '');
            }
            fclose($stream);
        }, $project->slug.($all ? '-editorial-' : '-approved-').now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}
