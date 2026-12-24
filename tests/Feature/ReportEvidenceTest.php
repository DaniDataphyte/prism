<?php

namespace Tests\Feature;

use App\Filament\Resources\Entries\Pages\EditEntry;
use App\Models\User;
use App\Services\ProjectRegistry;
use App\Services\PublishedEntries;
use App\Services\ReportEvidence;
use App\Services\ReviewService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class ReportEvidenceTest extends TestCase
{
    use DatabaseTransactions;

    public function test_two_reports_publish_one_incident_with_reviewed_disagreement(): void
    {
        $def = json_decode(file_get_contents(base_path('projects/security-observatory.json')), true);
        $def['slug'] = 'grouped-evidence-test';
        $def['fields'] = array_values(array_filter($def['fields'], fn ($f) => in_array($f['key'], ['title', 'published_at', 'fatalities', 'injuries'])));
        $project = app(ProjectRegistry::class)->sync($def);
        $user = User::factory()->create(['role' => 'admin']);
        $records = [];
        foreach ($project->sources()->limit(2)->get() as $i => $source) {
            $payload = ['title' => 'One incident', 'published_at' => '2026-06-01', 'fatalities' => $i ? 5 : 3];
            $records[] = $project->entries()->create(['source_id' => $source->id, 'source_url' => $source->url, 'url_hash' => hash('sha256', $source->url), 'content_hash' => hash('sha256', 'report'), 'config_version' => $project->config_version, 'title' => 'One incident', 'raw_payload' => $payload, 'working_payload' => $payload, 'collected_at' => now()])->refresh();
        }
        [$main,$second] = $records;
        $evidence = app(ReportEvidence::class);
        $this->actingAs($user);
        Filament::setCurrentPanel('project');
        Filament::setTenant($project);
        Filament::bootCurrentPanel();
        Livewire::test(EditEntry::class, ['record' => $main->id])
            ->callAction('reportEvidence', data: ['origin' => 'Police statement', 'claims' => ['fatalities' => 3]])->assertHasNoActionErrors();
        $this->assertSame(3, $main->refresh()->report_evidence['claims']['fatalities']);
        $evidence->save($second, $user, ['primary_entry_id' => $main->id, 'origin' => 'Hospital', 'claims' => ['fatalities' => 5]], $second->lock_version);
        $main->refresh();
        $review = app(ReviewService::class);
        try {
            $review->act($main, $user, $main->lock_version, 'approved');
            $this->fail('Conflicts need an editorial decision.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('fatalities', $e->errors());
        }
        $published = app(PublishedEntries::class);
        $main = $review->act($main, $user, $main->lock_version, 'approved', decisions: ['fatalities' => ['source' => 'disputed', 'reason' => 'Awaiting confirmation']]);
        $this->assertNull($main->published_payload['fatalities']);
        $this->assertSame(2, $main->published_evidence['outlet_count']);
        $this->assertSame(2, $main->published_evidence['identified_origin_count']);
        $this->assertSame(1, $published->query($project, true)->count());
        $main = $review->act($main, $user, $main->lock_version, 'approved', decisions: ['fatalities' => ['source' => $second->id, 'reason' => 'Hospital supplied updated count']]);
        $this->assertSame(5, $main->published_payload['fatalities']);
        $this->assertSame('resolved', $main->published_evidence['fields']['fatalities']['status']);
        $this->assertSame([3, 5], array_column(array_column($main->published_evidence['reports'], 'claims'), 'fatalities'));
        $this->assertStringContainsString('Hospital supplied updated count',TestResponse::fromBaseResponse($published->csv($project))->streamedContent());
    }
}
