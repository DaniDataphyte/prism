<?php

namespace Tests\Feature;

use App\Filament\Pages\BufferDeliveries;
use App\Filament\Pages\NedoPosts;
use App\Models\NedoPost;
use App\Models\NedoSubmission;
use App\Models\Project;
use App\Models\User;
use App\Services\NedoBuffer;
use App\Services\NedoCardPhotos;
use App\Services\NedoPublishing;
use App\Services\ProjectRegistry;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class NedoPublicationTest extends TestCase
{
    use DatabaseTransactions;

    private Project $project;

    private User $user;

    private array $ids;

    private const PHOTO = 'https://media.example.test/photo.png';

    protected function setUp(): void
    {
        parent::setUp();
        $this->project = app(ProjectRegistry::class)->sync(json_decode(file_get_contents(base_path('projects/nedo-election-updates.json')), true));
        $this->user = User::factory()->create(['role' => 'admin']);
        config(['nedo_import.media_hosts' => ['media.example.test']]);
        $image = imagecreatetruecolor(10, 10);
        imagefill($image, 0, 0, imagecolorallocate($image, 220, 50, 40));
        ob_start();
        imagepng($image);
        Http::fake([self::PHOTO => Http::response(ob_get_clean())]);
        $this->ids = [];
        foreach (['incident', 'pre'] as $i => $category) {
            $this->ids[] = NedoSubmission::create(['project_id' => $this->project->id, 'cycle_id' => 12, 'kind' => $i ? 'update' : 'incident', 'remote_id' => '42', 'location' => 'Ward A', 'category' => $category, 'summary' => 'Private source', 'payload' => ['private' => 'Do not publish', 'incidence_details' => ['time' => '09:00', 'media_files' => [self::PHOTO]]]])->id;
        }
    }

    private function copy(): array
    {
        return ['card_summary' => 'Voting began in Ward A.', 'photo_id' => NedoCardPhotos::id($this->ids[0].':incident', self::PHOTO), 'headline' => 'Observers report voting has started', 'caption' => 'A second observer reported voting in the same ward.', 'category' => 'during', 'format' => 'card', 'location' => 'Ward A', 'time_label' => '09:00 WAT', 'alt_text' => 'Election process update: voting started in Ward A.'];
    }

    public function test_card_alt_text_defaults_to_the_final_headline_and_accepts_an_override(): void
    {
        $service = app(NedoPublishing::class);
        $post = $service->draft($this->project, $this->user, $this->ids)->refresh();
        $copy = array_replace($this->copy(), ['headline' => 'Final edited headline', 'alt_text' => '']);
        $service->save($this->project, $this->user, $post, $post->revision, $copy);
        $this->assertSame('Final edited headline', $post->refresh()->alt_text);
        $copy['alt_text'] = 'Description written by the editor';
        $service->save($this->project, $this->user, $post, $post->revision, $copy);
        $this->assertSame($copy['alt_text'], $post->refresh()->alt_text);
    }

    public function test_editor_composes_and_publisher_previews_and_releases_only_public_copy(): void
    {
        $post = app(NedoPublishing::class)->draft($this->project, $this->user, $this->ids)->fresh();
        $url = '/api/v1/nedo/posts/'.$post->id;
        $this->getJson($url)->assertNotFound();
        $this->get($url.'/card.png')->assertNotFound();
        $this->actingAs($this->user);
        Filament::setCurrentPanel('project');
        Filament::setTenant($this->project);
        Filament::bootCurrentPanel();
        $this->get('/admin/workspaces/nedo-election-updates/observer-inbox')->assertOk();
        Livewire::test(NedoPosts::class)->callTableAction('edit', $post, data: $this->copy() + ['revision' => 1])->assertHasNoActionErrors();
        $post->refresh();
        $this->assertSame(2, $post->revision);
        $bytes = base64_decode($post->card_png);
        $this->assertSame([1300, 1300], array_slice(getimagesizefromstring($bytes), 0, 2));
        $card = imagecreatefromstring($bytes);
        $pixel = imagecolorsforindex($card, imagecolorat($card, 500, 650));
        $this->assertEqualsWithDelta(220, $pixel['red'], 3);
        $this->assertEqualsWithDelta(50, $pixel['green'], 3);
        $template = imagecreatefrompng(resource_path('nedo/card-template.png'));
        $this->assertEquals(imagecolorat($template, 500, 74), imagecolorat($card, 500, 74));
        Livewire::test(NedoPosts::class)->mountTableAction('preview', $post->id)
            ->assertMountedActionModalSee('data:image/png;base64,'.$post->card_png, false);
        Livewire::test(NedoPosts::class)->callTableAction('publish', $post, data: ['revision' => 2, 'channels' => []])->assertHasNoActionErrors();
        $this->getJson($url)->assertOk()->assertJsonPath('data.alt_text', $this->copy()['alt_text'])->assertJsonPath('data.caption', $this->copy()['caption'])->assertJsonMissingPath('data.submission_ids')->assertDontSee('Private source');
        $this->assertSame($bytes, $this->get($url.'/card.png')->assertOk()->getContent());
        $this->getJson('/api/v1/nedo/posts?category=during')->assertOk()->assertJsonFragment(['id' => $post->id]);
        $this->expectException(ValidationException::class);
        app(NedoPublishing::class)->save($this->project, $this->user, $post, 2, $this->copy());
    }

    public function test_other_projects_publications_are_excluded_and_media_only_pages_are_unavailable(): void
    {
        $other = app(ProjectRegistry::class)->sync(json_decode(file_get_contents(base_path('projects/election-issues-2027.json')), true));
        $otherPost = NedoPost::create(['project_id' => $other->id, 'submission_ids' => [], 'author_id' => $this->user->id, 'category' => 'incident', 'headline' => 'Private other project', 'format' => 'card', 'card_png' => base64_encode('private'), 'published_at' => now()]);
        $this->getJson('/api/v1/nedo/posts')->assertOk()->assertJsonMissing(['id' => $otherPost->id]);
        $this->getJson('/api/v1/nedo/posts/'.$otherPost->id)->assertNotFound();
        $this->get('/api/v1/nedo/posts/'.$otherPost->id.'/card.png')->assertNotFound();
        $this->actingAs($this->user)->get('/admin/workspaces/nedo-election-updates/project-scope')->assertNotFound();
    }

    public function test_delivery_page_cancels_local_queue_and_confirmed_remote_post(): void
    {
        $post = app(NedoPublishing::class)->draft($this->project, $this->user, $this->ids);
        $this->actingAs($this->user);
        Filament::setCurrentPanel('project');
        Filament::setTenant($this->project);
        Filament::bootCurrentPanel();
        config(['buffer.channels' => ['designated'], 'buffer.key' => 'test', 'buffer.organization' => 'test']);
        $delivery = $post->deliveries()->create(['channel_id' => 'designated', 'channel_name' => 'Newsroom', 'status' => 'failed']);
        $page = Livewire::test(BufferDeliveries::class);
        $page->callTableAction('retry', $delivery)->assertHasNoActionErrors();
        $this->assertSame('queued', $delivery->fresh()->status);
        $page->callTableAction('cancel', $delivery)->assertHasNoActionErrors();
        $this->assertSame('cancelled', $delivery->fresh()->status);
        Http::assertNothingSent();

        $delivery->update(['status' => 'accepted', 'external_id' => 'remote', 'remote_status' => 'scheduled']);
        Http::fake(['api.buffer.com' => fn (Request $request) => Http::response(['data' => str_contains($request['query'], 'mutation')
            ? ['deletePost' => ['id' => 'remote']] : ['post' => ['id' => 'remote', 'status' => 'scheduled', 'allowedActions' => ['deletePost']]]])]);
        $page->callTableAction('cancel', $delivery)->assertHasNoActionErrors();
        $this->assertSame('cancelled', $delivery->fresh()->status);
        $this->assertSame('deleted', $delivery->fresh()->remote_status);
        $page->assertTableActionHidden('retry', $delivery->fresh());
    }

    public function test_removed_channel_cannot_send_or_be_queued_by_retry(): void
    {
        Http::fake();
        $service = app(NedoPublishing::class);
        $post = $service->draft($this->project, $this->user, $this->ids)->fresh();
        $service->save($this->project, $this->user, $post, 1, $this->copy());
        $service->publish($this->project, $this->user, $post, 2, []);
        $delivery = $post->deliveries()->create(['channel_id' => 'removed', 'channel_name' => 'Former destination']);
        config(['buffer.channels' => ['designated']]);
        $this->artisan('nedo:deliver')->assertSuccessful();
        $this->assertSame('failed', $delivery->fresh()->status);
        $this->actingAs($this->user);
        Filament::setCurrentPanel('project');
        Filament::setTenant($this->project);
        Filament::bootCurrentPanel();
        Livewire::test(NedoPosts::class)->assertTableActionHidden('retry', $post->fresh());
        Http::assertNotSent(fn (Request $request) => $request->url() !== self::PHOTO);
    }

    public function test_distribution_uploads_preview_and_handles_channels_independently(): void
    {
        config(['buffer.key' => 'fake', 'buffer.organization' => 'test-org', 'buffer.channels' => ['a', 'b']]);
        $attempts = [];
        Http::preventStrayRequests();
        Http::fake(function (Request $request) use (&$attempts) {
            if ($request->url() === self::PHOTO) {
                return null;
            }
            if ($request->url() === 'https://uploads.buffer.com/uploads') {
                $this->assertStringStartsWith("\x89PNG", $request->body());

                return Http::response(['id' => 'asset', 'status' => 'ready'], 201);
            }
            if (str_contains($request['query'], 'channels(')) {
                return Http::response(['data' => ['channels' => [
                    ['id' => 'a', 'displayName' => 'First', 'service' => 'facebook', 'name' => 'First'],
                    ['id' => 'b', 'displayName' => 'Second', 'service' => 'linkedin', 'name' => 'Second']]]]);
            }
            if (str_contains($request['query'], 'createPost')) {
                $input = $request['variables']['input'];
                $attempts[] = $input['channelId'];
                $this->assertSame($this->copy()['caption'], $input['text']);
                $this->assertSame('asset', $input['assets'][0]['image']['id']);
                $this->assertSame($this->copy()['alt_text'], $input['assets'][0]['image']['metadata']['altText']);

                return Http::response(['data' => ['createPost' => $input['channelId'] === 'a' ? ['post' => ['id' => 'buffer-a', 'status' => 'scheduled']] : ['message' => 'Channel requires attention']]]);
            }

            return Http::response(['data' => ['post' => ['id' => 'buffer-a', 'status' => 'sent']]]);
        });
        $service = app(NedoPublishing::class);
        $post = $service->draft($this->project, $this->user, $this->ids)->fresh();
        $service->save($this->project, $this->user, $post, 1, $this->copy());
        $service->publish($this->project, $this->user, $post, 2, ['a', 'b', 'a']);
        $service->publish($this->project, $this->user, $post, 2, ['a', 'b']);
        $this->artisan('nedo:deliver')->assertSuccessful();
        $this->artisan('nedo:deliver')->assertSuccessful();
        $this->assertSame(['a', 'b'], $attempts);
        $first = $post->deliveries()->where('channel_id', 'a')->sole();
        $this->assertSame('accepted', $first->status);
        app(NedoBuffer::class)->refresh($first);
        $this->assertSame('sent', $first->fresh()->status);
        $this->assertSame('failed', $post->deliveries()->where('channel_id', 'b')->sole()->status);
    }
}
