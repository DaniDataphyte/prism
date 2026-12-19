<?php

namespace Tests\Feature;

use App\Jobs\CollectSource;
use App\Models\CollectionRun;
use App\Services\CollectionDispatcher;
use App\Services\EntryIngestor;
use App\Services\ProjectRegistry;
use App\Services\ScraperRunner;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CollectionHandoffTest extends TestCase
{
    use DatabaseTransactions;

    public function test_one_tick_drains_eighteen_sources_and_shares_turns_with_another_project(): void
    {
        Queue::fake();
        foreach (['election-issues-2027' => 18, 'security-observatory' => 2] as $slug => $count) {
            $project = app(ProjectRegistry::class)->sync(json_decode(file_get_contents(base_path("projects/$slug.json")), true));
            $project->update(['is_active' => true, 'starts_on' => now()->startOfDay()]);
            $project->sources()->orderBy('id')->limit($count)->update(['is_enabled' => true]);
        }
        $runner = $this->mock(ScraperRunner::class);
        $runner->shouldReceive('run')->times(20)->andReturn(['items' => [], 'errors' => [], 'skipped' => 0]);
        app(CollectionDispatcher::class)->tick();
        $turns = [];
        for ($i = 0; $i < 20; $i++) {
            $run = CollectionRun::where('status', 'queued')->sole();
            $turns[] = $run->project->slug;
            (new CollectSource($run->id))->handle($runner, app(EntryIngestor::class));
        }
        $this->assertNotEquals($turns[0], $turns[1]);
        $this->assertSame(18, array_count_values($turns)['election-issues-2027']);
        $this->assertEquals(20, CollectionRun::where('status', 'completed')->count());
        $this->assertFalse(CollectionRun::whereIn('status', ['queued', 'running', 'waiting'])->exists());
        Queue::assertPushed(CollectSource::class, 20);
    }
}
