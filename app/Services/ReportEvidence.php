<?php

namespace App\Services;

use App\Models\Entry;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReportEvidence
{
    public function save(Entry $entry, User $actor, array $data, int $version): void
    {
        abort_unless($actor->allowsProject($entry->project, 'review') && $entry->project->reporting, 403);
        DB::transaction(function () use ($entry, $actor, $data, $version) {
            $project = Project::lockForUpdate()->findOrFail($entry->project_id);
            $entry = $project->entries()->lockForUpdate()->findOrFail($entry->id);
            $parent = filled($data['primary_entry_id'] ?? null) ? $project->entries()->lockForUpdate()->findOrFail($data['primary_entry_id']) : null;
            if ($entry->lock_version !== $version || ($parent && ($parent->is($entry) || $parent->primary_entry_id || $project->entries()->where('primary_entry_id', $entry->id)->exists()))) {
                throw ValidationException::withMessages(['primary_entry_id' => 'Reload the entry and choose a primary record in this project.']);
            }
            if ($parent && $entry->published_at && $project->reporting['unit'] !== 'article') {
                throw ValidationException::withMessages(['primary_entry_id' => 'Withdraw this separate publication before linking it as supporting evidence.']);
            }
            $claimsProject = clone $project;
            $claimsProject->field_schema = collect($project->field_schema)->whereIn('key', $project->reporting['compare'] ?? [])->map(fn ($f) => array_replace($f, ['required_on_draft' => false]))->values()->all();
            $claims = app(ProjectFields::class)->validate($claimsProject, $data['claims'] ?? []);
            $evidence = ['claims' => $claims, 'origin' => ($project->reporting['origins'] ?? false) ? trim($data['origin'] ?? '') : null];
            $before = [$entry->primary_entry_id, $entry->report_evidence];
            $status = $entry->status;
            if ($project->reporting['unit'] !== 'article') {
                $status = $parent ? 'supporting' : ($status === 'supporting' ? 'pending' : $status);
            }
            $entry->update(['status' => $status, 'primary_entry_id' => $parent?->id, 'report_evidence' => $evidence, 'lock_version' => $version + 1]);
            $entry->events()->create(['action' => 'evidence_saved', 'user_id' => $actor->id, 'snapshot' => ['before' => $before, 'after' => [$parent?->id, $evidence]]]);
        });
    }

    public function candidates(Entry $record, string $search = ''): array
    {
        $query = $record->project->entries()->with('source')->whereKeyNot($record->id)->whereNull('primary_entry_id');
        if ($search !== '') {
            $query->where('title', 'like', '%'.$search.'%');
        } else {
            $details = $record->working_payload;
            $query->where(function ($q) use ($record, $details) {
                $q->where('title', $record->title);
                foreach (['lga', 'place', 'date'] as $key) {
                    if (filled($details[$key] ?? null)) {
                        $q->orWhere('working_payload->'.$key, $details[$key]);
                    }
                }
            });
        }

        return $query->latest('article_published_at')->limit(40)->get()->mapWithKeys(fn ($e) => [$e->id => $e->title.' · '.$e->source->name.' · '.$e->article_published_at?->toDateString()])->all();
    }

    public function summary(Entry $entry): array
    {
        $project = $entry->project;
        $primary = $entry->primary_entry_id ?? $entry->id;
        $rows = $project->entries()->with('source')->where(fn ($q) => $q->whereKey($primary)->orWhere('primary_entry_id', $primary))->orderBy('id')->get();
        $reports = [];
        foreach ($rows as $row) {
            $reports[] = ['id' => $row->id, 'outlet' => $row->source->name, 'source_id' => $row->source_id, 'url' => $row->source_url, 'reported_at' => $row->article_published_at?->toIso8601String(), 'origin' => $row->report_evidence['origin'] ?? null, 'claims' => Arr::only($row->report_evidence['claims'] ?? [], $project->reporting['compare'] ?? [])];
        }
        $fields = [];
        foreach ($project->reporting['compare'] ?? [] as $key) {
            $values = collect($reports)->pluck('claims.'.$key)->filter(fn ($v) => filled($v))->uniqueStrict();
            $fields[$key] = ['status' => match (true) {
                $values->count() > 1 => 'disputed',$values->isEmpty() => 'unknown',default => 'reported'
            }];
        }
        $summary = ['unit' => $project->reporting['unit'], 'record_id' => $primary, 'report_count' => count($reports), 'outlet_count' => $rows->pluck('source_id')->unique()->count(), 'reports' => $reports, 'fields' => $fields];
        if ($project->reporting['origins'] ?? false) {
            $summary['identified_origin_count'] = collect($reports)->pluck('origin')->filter()->map(fn ($v) => mb_strtolower(trim($v)))->unique()->count();
        }

        return $summary;
    }
}
