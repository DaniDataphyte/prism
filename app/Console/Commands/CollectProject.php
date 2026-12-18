<?php

namespace App\Console\Commands;

use App\Models\Project;
use App\Services\CollectionDispatcher;
use Illuminate\Console\Command;

class CollectProject extends Command
{
    protected $signature = 'prism:collect {project?}';

    protected $description = 'Queue enabled sources for active projects';

    public function handle(CollectionDispatcher $dispatcher): int
    {
        $query = Project::where('is_active', true);
        if ($slug = $this->argument('project')) {
            $query->where('slug', $slug);
        }
        $count = 0;
        foreach ($query->get() as $project) {
            $count += $dispatcher->dispatch($project);
        }
        $this->info("Queued {$count} source runs.");

        return self::SUCCESS;
    }
}
