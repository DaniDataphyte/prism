<?php

namespace Tests\Feature;

use App\Filament\Tables\ScrapingDay;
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

    public function test_review_groups_follow_target_days_and_use_lagos_publication_days_for_older_entries(): void
    {
        $project = app(ProjectRegistry::class)->sync(json_decode(file_get_contents(base_path('projects/election-issues-2027.json')), true));
        $source = $project->sources()->firstOrFail();
        $run = $project->runs()->create(['source_id' => $source->id, 'config_version' => $project->config_version, 'target_day' => '2026-02-01']);
        $ids = [];
        foreach ([[$run->id, '2026-02-04 08:00:00', '2026-02-05'], [null, '2026-02-01 23:30:00', '2026-02-02']] as [$runId, $published, $collected]) {
            $ids[] = $project->entries()->create([
                'source_id' => $source->id, 'collection_run_id' => $runId, 'config_version' => $project->config_version,
                'source_url' => $source->url, 'url_hash' => hash('sha256', $published), 'content_hash' => hash('sha256', $published),
                'title' => 'Sample', 'raw_payload' => [], 'working_payload' => [], 'article_published_at' => $published, 'collected_at' => $collected,
            ])->id;
        }

        $rows = ScrapingDay::group()->orderQuery($project->entries()->whereKey($ids)->getQuery(), 'desc')->get();
        $this->assertSame(array_reverse($ids), $rows->modelKeys());
        $this->assertSame(['2026-02-02', '2026-02-01'], $rows->pluck('scraping_day')->all());
    }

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
