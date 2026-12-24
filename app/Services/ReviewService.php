<?php

namespace App\Services;

use App\Models\Entry;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ReviewService
{
    public function additionalIncident(Entry $source, User $user): Entry
    {
        abort_unless(($source->project->reporting['unit'] ?? '') === 'incident' && $user->allowsProject($source->project, 'review'), 403);

        return DB::transaction(function () use ($source, $user) {
            $entry = Entry::create($source->only(['project_id', 'source_id', 'collection_run_id', 'source_url', 'content_hash', 'config_version', 'article_published_at', 'collected_at', 'raw_payload']) + [
                'title' => $source->raw_payload['title'],
                'url_hash' => hash('sha256', (string) Str::uuid()),
                'working_payload' => collect($source->raw_payload)->only(['title', 'summary', 'body', 'author', 'published_at', 'source_url'])->all(),
                'incident_assessment' => ['split_from' => $source->id, 'scope' => 'Additional incident', 'reason' => 'Enter the details for this incident from the shared report', 'excerpt' => '', 'suggestions' => [], 'evidence' => []],
            ]);
            $entry->events()->create(['action' => 'incident_split', 'user_id' => $user->id, 'snapshot' => ['from_entry_id' => $source->id]]);

            return $entry;
        });
    }

    public function act(Entry $entry, User $user, int $version, string $action, array $payload = [], ?string $notes = null, array $decisions = []): Entry
    {
        abort_unless($user->allowsProject($entry->project, in_array($action, ['approved', 'withdrawn'], true) ? 'publish' : 'review'), 403);
        abort_unless(in_array($action, ['saved', 'approved', 'rejected', 'withdrawn'], true), 422);

        return DB::transaction(function () use ($entry, $user, $version, $action, $payload, $notes, $decisions) {
            if ($action === 'approved' && $entry->project->reporting) {
                Project::lockForUpdate()->findOrFail($entry->project_id);
            }
            $current = Entry::whereKey($entry->id)->lockForUpdate()->firstOrFail();
            if ($current->lock_version !== $version) {
                throw ValidationException::withMessages(['data.working_payload.title' => 'This entry changed in another session. Reload before continuing.']);
            }
            if ($action === 'saved') {
                $payload = $this->validatePayload($current, array_replace($current->working_payload, $payload), false);
                $current->working_payload = $payload;
                $current->title = $payload['title'];
                $current->status = 'pending';
            }
            if ($action === 'approved') {
                $values = $current->working_payload;
                $project = clone $current->project;
                if ($project->reporting) {
                    if ($current->primary_entry_id && $project->reporting['unit'] !== 'article') {
                        throw ValidationException::withMessages(['title' => 'Publish the primary record for this group.']);
                    }
                    $summary = app(ReportEvidence::class)->summary($current);
                    $disputed = [];
                    foreach ($summary['fields'] as $key => $field) {
                        if ($field['status'] === 'reported' && $project->reporting['unit'] !== 'article') {
                            $values[$key] = collect($summary['reports'])->pluck('claims.'.$key)->first(fn ($v) => filled($v));
                        }
                        if ($field['status'] !== 'disputed' || $project->reporting['unit'] === 'article') {
                            continue;
                        }
                        $decision = $decisions[$key] ?? [];
                        $source = $decision['source'] ?? null;
                        $report = collect($summary['reports'])->firstWhere('id', $source);
                        if (blank($decision['reason'] ?? null) || ($source !== 'disputed' && ! filled($report['claims'][$key] ?? null))) {
                            throw ValidationException::withMessages([$key => 'Review the conflicting reports and record a decision.']);
                        }
                        $summary['fields'][$key] = ['status' => $source === 'disputed' ? 'disputed' : 'resolved', 'report_id' => $report['id'] ?? null, 'reason' => $decision['reason']];
                        if ($source === 'disputed') {
                            $disputed[] = $key;
                        }
                        $values[$key] = $source === 'disputed' ? null : $report['claims'][$key];
                    }
                    $project->field_schema = collect($project->field_schema)->map(fn ($f) => in_array($f['key'], $disputed, true) ? array_replace($f, ['required' => false, 'required_on_draft' => false]) : $f)->all();
                    $current->published_evidence = $summary;
                }
                $approved = app(ProjectFields::class)->validate($project, $values, true);
                $approved['source_url'] = $current->source_url;
                $approved['outlet'] = $current->source->name;
                $current->published_payload = $approved;
                $current->published_at = now();
                $current->status = 'approved';
            }
            if ($action === 'rejected') {
                if (! trim($notes ?? '')) {
                    throw ValidationException::withMessages(['notes' => 'Give a reason for rejecting this entry.']);
                }
                $current->status = 'rejected';
            }
            if ($action === 'withdrawn') {
                $current->status = 'pending';
                $current->published_payload = null;
                $current->published_evidence = null;
                $current->published_at = null;
            }
            if ($action === 'saved' || $notes !== null) {
                $current->review_notes = $notes;
            }
            if ($current->primary_entry_id && ($current->project->reporting['unit'] ?? 'article') !== 'article' && $action === 'saved') {
                $current->status = 'supporting';
            }
            $current->reviewed_by = $user->id;
            $current->reviewed_at = now();
            $current->lock_version++;
            $current->save();
            $current->events()->create(['user_id' => $user->id, 'action' => $action, 'snapshot' => ['working' => $current->working_payload, 'published' => $current->published_payload, 'evidence' => $current->published_evidence], 'notes' => $notes]);

            return $current;
        });
    }

    private function validatePayload(Entry $entry, array $payload, bool $publish): array
    {
        return app(ProjectFields::class)->validate($entry->project, $payload, $publish);
    }
}
