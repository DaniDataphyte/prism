<?php

namespace Tests\Feature;

use App\Jobs\CollectSource;
use App\Services\CollectionDispatcher;
use App\Services\EntryIngestor;
use App\Services\ProjectRegistry;
use App\Services\ScraperRunner;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class DailyCollectionTest extends TestCase
{
    use DatabaseTransactions;

    public function test_history_finishes_a_day_across_sources_before_advancing_and_preserves_gaps(): void
    {
        Queue::fake();
        $this->travelTo(Carbon::parse('2026-08-21 12:00:00 UTC'));
        $definition = json_decode(file_get_contents(base_path('projects/election-issues-2027.json')), true);
        $definition['sources'] = array_slice($definition['sources'], 0, 2);
        $url = $definition['sources'][0]['url'].'/archive';
        $definition['sources'][0]['archive_days']['2026-08-19'] = ['pages' => [$url], 'exhaustive' => true];
        $project = app(ProjectRegistry::class)->sync($definition);
        $project->update(['is_active' => true, 'next_collection_at' => now()->addHour()]);
        $source = $project->sources()->orderBy('id')->firstOrFail();
        $source->update(['is_enabled' => true]);
        $dispatcher = app(CollectionDispatcher::class);
        $dispatcher->tick();
        $first = $project->runs()->where('status', 'queued')->sole();
        $this->assertSame('2026-08-19', $first->target_day);
        $this->assertEquals(1, $project->runs()->where('status', 'gap')->count());
        $runner = $this->mock(ScraperRunner::class);
        $runner->shouldReceive('run')->twice()->andReturn(
            ['items' => [], 'skipped' => 0, 'errors' => [], 'remaining' => [$url.'/story']],
            ['items' => [], 'skipped' => 1, 'errors' => [], 'remaining' => []]
        );
        (new CollectSource($first->id))->handle($runner, app(EntryIngestor::class));
        $this->assertFalse($project->runs()->where('target_day', '2026-08-20')->exists());
        $this->assertSame([$url.'/story'], $first->fresh()->checkpoint['remaining']);
        (new CollectSource($first->id))->handle($runner, app(EntryIngestor::class));
        $this->assertSame('completed', $first->fresh()->status);
        $this->assertSame(2, $project->runs()->where('target_day', '2026-08-20')->where('status', 'gap')->count());
        $this->assertSame(1, $project->runs()->where('target_day', '2026-08-19')->where('status', 'gap')->count());
    }

    public function test_midnight_opens_today_and_closes_yesterday_only_once(): void
    {
        Queue::fake();
        $this->travelTo(Carbon::parse('2026-08-19 22:59:00 UTC'));
        $definition = json_decode(file_get_contents(base_path('projects/election-issues-2027.json')), true);
        $project = app(ProjectRegistry::class)->sync($definition);
        $project->update(['is_active' => true]);
        $project->sources()->first()->update(['is_enabled' => true]);
        $dispatcher = app(CollectionDispatcher::class);
        $dispatcher->tick();
        $project->runs()->where('kind', 'refresh')->update(['status' => 'completed', 'finished_at' => now()]);
        $this->travel(1)->minutes();
        $dispatcher->tick();
        $dispatcher->tick();
        $this->assertSame('2026-08-19', $project->runs()->where('kind', 'closing')->sole()->target_day);
    }
}
