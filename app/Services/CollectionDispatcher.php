<?php

namespace App\Services;

use App\Jobs\CollectSource;
use App\Models\CollectionRun;
use App\Models\Project;
use Illuminate\Support\Facades\DB;

class CollectionDispatcher
{
    public function dispatch(Project $project, ?int $userId = null): int
    {
        return DB::transaction(function () use ($project, $userId) {
            $project = Project::whereKey($project->id)->lockForUpdate()->firstOrFail();
            if (! $project->is_active) {
                return 0;
            }
            $count = 0;
            foreach ($project->sources()->where('is_enabled', true)->where('paused_by_editor', false)->get() as $source) {
                if (CollectionRun::where('source_id', $source->id)->whereIn('status', ['queued', 'running'])->exists()) {
                    continue;
                }
                $run = CollectionRun::create(['project_id' => $project->id, 'source_id' => $source->id, 'requested_by' => $userId, 'config_version' => $project->config_version]);
                CollectSource::dispatch($run->id)->onQueue('scraping')->afterCommit();
                $count++;
            }

            return $count;
        });
    }
}
