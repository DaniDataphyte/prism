<?php

namespace Tests\Feature;

use App\Filament\Pages\NedoInbox;
use App\Models\NedoImportSetting;
use App\Models\NedoPost;
use App\Models\NedoSubmission;
use App\Models\Project;
use App\Models\User;
use App\Services\NedoCardPhotos;
use App\Services\NedoEvidence;
use App\Services\NedoPublishing;
use App\Services\ProjectRegistry;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class NedoComposerTest extends TestCase
{
    use DatabaseTransactions;

    private Project $project;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->project = app(ProjectRegistry::class)->sync(json_decode(file_get_contents(base_path('projects/nedo-election-updates.json')), true));
        NedoImportSetting::updateOrCreate(['project_id' => $this->project->id], ['cycle_id' => 15, 'cycle_name' => 'Pilot']);
        $this->actingAs($this->editor = User::factory()->create(['role' => 'admin']));
        Filament::setCurrentPanel('project');
        Filament::setTenant($this->project);
        Filament::bootCurrentPanel();
    }

    private function report(string $id, string $ward, string $time): NedoSubmission
    {
        return NedoSubmission::create([
            'project_id' => $this->project->id, 'cycle_id' => 15, 'kind' => 'update', 'remote_id' => $id,
            'category' => 'pre', 'summary' => 'Staging update', 'payload' => [
                'location' => ['registration_area' => $ward, 'polling_unit' => 'Unused polling unit'],
                'questionnaire' => ['questions' => [
                    ['title' => 'Departure', 'type' => 'time', 'wording' => 'What time did election officials and materials depart from the LGA office to RAC?'],
                    ['title' => 'Unselected question', 'wording' => 'Other details?'],
                ]],
                'answers' => [['value' => $time, 'evidence' => ['https://example.test/private.jpg']], ['value' => 'Unselected answer']],
            ],
        ]);
    }

    public function test_image_selection_uses_its_answer_location_and_reported_time(): void
    {
        $row = $this->report('image-test', 'Kungurki', '04:55');
        $key = NedoEvidence::key($row, 0);
        $photo = NedoCardPhotos::id($key, 'https://example.test/private.jpg');
        Livewire::test(NedoInbox::class)->call('useCardPhoto', NedoEvidence::key($row, 1), $photo)
            ->assertHasErrors('photo_id')
            ->call('useCardPhoto', $key, $photo)->assertHasNoErrors()
            ->assertSet('selected', [$key])->assertSet('copy.format', 'card')
            ->assertSet('copy.location', 'Kungurki')->assertSet('copy.time_label', '04:55')
            ->assertSet('copy.photo_id', $photo)->set('selected', [])->assertSet('copy.photo_id', '');
    }

    public function test_selection_summarises_locations_and_preserves_edits_and_disagreement(): void
    {
        $a = NedoEvidence::key($this->report('a', 'Kungurki', '04:55'), 0);
        $b = NedoEvidence::key($this->report('b', 'Makera', '05:20'), 0);
        $c = NedoEvidence::key($this->report('c', 'Kungurki', '05:00'), 0);
        $page = Livewire::test(NedoInbox::class)->set('selected', [$a]);
        $this->assertSame('An observer in Kungurki ward reported that election officials and materials departed from the LGA office for the RAC at 04:55.', $page->get('copy.caption'));
        $page->set('selected', [$a, $b]);
        $this->assertStringContainsString('Kungurki ward — 04:55', $page->get('copy.card_summary'));
        $this->assertStringContainsString('Makera ward — 05:20', $page->get('copy.card_summary'));
        $this->assertNotSame($page->get('copy.caption'), $page->get('copy.card_summary'));
        $this->assertStringContainsString('across 2 locations', $page->get('copy.caption'));
        $this->assertStringContainsString('05:20', $page->get('copy.caption'));
        $page->set('copy.caption', 'Editor wording')->set('selected', [$a, $b, $c])->assertSet('copy.caption', 'Editor wording')
            ->call('applyTemplate');
        $this->assertStringContainsString('across 2 locations', $page->get('copy.caption'));
        $this->assertStringContainsString('different responses', $page->get('copy.caption'));
        $this->assertStringContainsString('04:55 / 05:00', $page->get('copy.caption'));
    }

    public function test_only_selected_answer_is_claimed_atomically_and_links_to_published_post(): void
    {
        $report = $this->report('a', 'Kungurki', '04:55');
        $a = NedoEvidence::key($report, 0);
        $b = NedoEvidence::key($report, 1);
        foreach ([[$a], [$a, $b]] as $selection) {
            Livewire::test(NedoInbox::class)->set('selected', $selection)->call('saveDraft')->assertHasNoErrors();
        }
        [$first,$second] = NedoPost::where('project_id', $this->project->id)->orderBy('id')->get();
        $service = app(NedoPublishing::class);
        $service->publish($this->project, $this->editor, $first, $first->revision, []);
        $service->publish($this->project, $this->editor, $first, $first->revision, []);
        try {
            $service->publish($this->project, User::factory()->create(['role' => 'admin']), $second, $second->revision, []);
            $this->fail('Competing publication should fail.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('channels', $e->errors());
        }
        $this->assertNull($second->fresh()->published_at);
        $this->assertSame([$a => $first->id], NedoEvidence::used([$a, $b]));
        Livewire::test(NedoInbox::class)->assertSee('Used in published post #'.$first->id)
            ->set('selected', [$b])->call('saveDraft')->assertHasNoErrors();
        $this->getJson('/api/v1/nedo/posts/'.$first->id)->assertOk()->assertJsonMissingPath('data.evidence_keys');
    }

    public function test_inbox_preview_keeps_the_filters_and_clears_the_composer_after_either_decision(): void
    {
        config(['buffer.key' => 'test', 'buffer.organization' => 'org', 'buffer.channels' => ['pilot', 'second']]);
        Http::fake(['api.buffer.com' => Http::response(['data' => ['channels' => [
            ['id' => 'pilot', 'displayName' => 'Pilot channel', 'service' => 'test'],
            ['id' => 'second', 'displayName' => 'Second channel', 'service' => 'test'],
            ['id' => 'excluded', 'displayName' => 'Excluded channel', 'service' => 'test'],
        ]]])]);
        $key = NedoEvidence::key($this->report('preview', 'Makera', '07:10'), 0);
        $page = Livewire::test(NedoInbox::class)->set('filters.phase', 'pre')->set('selected', [$key])
            ->call('saveDraft')->assertNoRedirect()->assertSee('Preview post')->assertSee('Pilot channel')->assertSet('channels', ['pilot', 'second'])
            ->assertSee('Back to composer');
        $id = $page->get('previewId');
        $additional = NedoEvidence::key($this->report('extra', 'Kungurki', '07:30'), 0);
        $page->set('channels', ['pilot'])->set('selected', [$key, $additional])->set('copy.caption', 'Updated before approval')
            ->call('saveDraft')->assertHasNoErrors()->assertSet('previewId', $id)->assertSet('channels', ['pilot'])
            ->call('finishDraft')->assertSet('selected', [])->assertSet('copy.caption', '')->assertSet('previewId', null);
        $draft = NedoPost::where('project_id', $this->project->id)->sole();
        $this->assertNull($draft->published_at);
        $this->assertSame([$key, $additional], $draft->evidence_keys);
        $this->assertSame('Updated before approval', $draft->caption);
        $page->set('selected', [$key])->call('saveDraft')->set('channels', ['invalid'])->call('publishPreview')
            ->assertHasErrors('channels')->assertSet('selected', [$key])
            ->set('channels', ['pilot'])->call('publishPreview')->assertSet('previewId', null)
            ->assertSet('filters.phase', 'pre')->assertSet('selected', [])->assertSet('copy.headline', '');
        $published = NedoPost::where('project_id', $this->project->id)->whereNotNull('published_at')->sole();
        $this->assertSame('pilot', $published->deliveries()->sole()->channel_id);
    }

    public function test_multi_evidence_rewrite_requires_a_fresh_card_summary_and_undo_restores_it(): void
    {
        config(['editorial_ai.key' => 'test']);
        $keys = [
            NedoEvidence::key($this->report('a', 'Kungurki', '04:55'), 0),
            NedoEvidence::key($this->report('b', 'Makera', '05:20'), 0),
        ];
        $draft = ['headline' => 'Two departures reported', 'caption' => 'Observers recorded departures at 04:55 in Kungurki and 05:20 in Makera.'];
        $reply = fn ($fields) => ['choices' => [['message' => ['content' => json_encode($fields)]]]];
        $summary = 'Departures were reported in Kungurki at 04:55 and Makera at 05:20.';
        Http::fakeSequence('api.openai.com/*')->push($reply($draft))->push($reply($draft + ['card_summary' => $summary]))
            ->push($reply($draft + ['card_summary' => 'Edited summary']))->push($reply($draft));
        Livewire::test(NedoInbox::class)->set('selected', $keys)->set('copy.card_summary', 'Edited summary')->set('copy.caption', 'Edited caption')
            ->call('writeWithAi')->assertHasNoErrors()->assertSet('copy.card_summary', $summary)->assertSet('copy.caption', $draft['caption'])
            ->call('undoRewrite')->assertSet('copy.card_summary', 'Edited summary')->assertSet('copy.caption', 'Edited caption')
            ->call('writeWithAi')->assertHasErrors('ai')->assertSet('copy.card_summary', 'Edited summary')->assertSet('copy.caption', 'Edited caption');
    }

    public function test_headline_only_rewrite_retries_and_applies_both_fields_together(): void
    {
        config(['editorial_ai.key' => 'test']);
        $same = ['choices' => [['message' => ['content' => '{"headline":"Partial change","caption":"EDITED   copy"}']]]];
        $updated = ['choices' => [['message' => ['content' => '{"headline":"Departure reported","caption":"At 04:55, officials departed for the RAC."}']]]];
        Http::fakeSequence('api.openai.com/*')->push($same)->push($updated)->push($same)->push($same);
        $key = NedoEvidence::key($this->report('a', 'Kungurki', '04:55'), 0);
        Livewire::test(NedoInbox::class)->set('selected', [$key])->set('copy.caption', 'Edited copy')
            ->call('writeWithAi')->assertHasNoErrors()->assertDispatched('caption-rewritten')
            ->assertSet('copy.headline', 'Departure reported')->assertSet('copy.caption', 'At 04:55, officials departed for the RAC.')
            ->call('undoRewrite')->assertSet('copy.caption', 'Edited copy')
            ->call('writeWithAi')->assertHasErrors('ai')->assertSet('copy.headline', 'Departure')->assertSet('copy.caption', 'Edited copy');
        Http::assertSentCount(4);
    }

    public function test_ai_uses_project_guidance_and_selected_text_only_and_supports_undo_and_failure(): void
    {
        config(['editorial_ai.key' => 'test']);
        $this->project->update(['ai_settings' => ['enabled' => true, 'instructions' => 'Attribute reports', 'examples' => 'Example tone']]);
        Http::fakeSequence('api.openai.com/*')->push(['choices' => [['message' => ['content' => '{"headline":"Rewritten","caption":"Rewritten caption"}']]]])->pushStatus(503);
        $key = NedoEvidence::key($this->report('a', 'Kungurki', '04:55'), 0);
        $page = Livewire::test(NedoInbox::class)->set('selected', [$key])->set('copy.caption', 'Edited copy')
            ->call('writeWithAi')->assertHasNoErrors()->assertSet('copy.headline', 'Rewritten')->assertSet('copy.caption', 'Rewritten caption')
            ->call('undoRewrite')->assertSet('copy.headline', 'Departure')->assertSet('copy.caption', 'Edited copy')
            ->call('writeWithAi')->assertHasErrors('ai')->assertSet('copy.caption', 'Edited copy');
        Http::assertSent(function (Request $request) {
            $data = json_decode($request['messages'][1]['content'], true);

            return count($data['selected_evidence']) === 1 && $data['selected_evidence'][0]['response'] === '04:55'
                && $data['current_copy']['caption'] === 'Edited copy'
                && str_contains($request['messages'][0]['content'], 'Example tone')
                && ! str_contains($request->body(), 'Unselected') && ! str_contains($request->body(), 'private.jpg') && ! str_contains($request->body(), 'Unused polling unit');
        });
    }
}
