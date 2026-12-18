<?php

namespace App\Console\Commands;

use App\Models\Project;
use Illuminate\Console\Command;

class SourceRequests extends Command
{
    protected $signature = 'prism:source-requests {project} {--resolve=} {--dismiss=} {--source= : Imported source slug for resolving an addition or correction} {--note=}';

    protected $description = 'List source suggestions and corrections, or record their developer resolution';

    public function handle(): int
    {
        $project = Project::where('slug', $this->argument('project'))->firstOrFail();
        $requests = $project->sourceRequests();
        if ($this->option('resolve') && $this->option('dismiss')) {
            $this->error('Choose resolve or dismiss.');

            return self::FAILURE;
        }
        if ($id = $this->option('resolve') ?: $this->option('dismiss')) {
            $request = $requests->findOrFail($id);
            if ($request->status !== 'pending') {
                $this->error('This request has already been reviewed.');

                return self::FAILURE;
            }
            if (! trim($this->option('note') ?? '')) {
                $this->error('Provide a resolution note.');

                return self::FAILURE;
            }
            $source = null;
            if ($this->option('resolve') && $request->kind !== 'issue') {
                $source = $project->sources()->where('slug', $this->option('source'))->first();
                if (! $source || ! in_array($source->health, ['sample-verified', 'healthy'], true) || ! $source->last_checked_at) {
                    $this->error('First import the definition and pass an article sample; then provide --source=SLUG.');

                    return self::FAILURE;
                }
                if ($request->source_id && $request->source_id !== $source->id) {
                    $this->error('The source does not match this correction request.');

                    return self::FAILURE;
                }
            }
            $request->update(['status' => $this->option('dismiss') ? 'dismissed' : 'resolved', 'resolution' => $this->option('note'), 'resolved_at' => now(), 'source_id' => $source?->id ?? $request->source_id]);
            $this->info('Resolution recorded. Source activation and editor pause controls were not changed.');

            return self::SUCCESS;
        }
        $this->table(['ID', 'Type', 'Source', 'Website', 'Feed', 'Notes'], $requests->where('status', 'pending')->get()->map(fn ($r) => [$r->id, $r->kind, $r->name, $r->proposed_url, $r->feed_url, $r->notes]));

        return self::SUCCESS;
    }
}
