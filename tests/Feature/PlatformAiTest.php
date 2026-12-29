<?php

namespace Tests\Feature;

use App\Filament\Access\PlatformAi;
use App\Models\PlatformAiSetting;
use App\Models\Project;
use App\Models\User;
use App\Services\EditorialAi;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class PlatformAiTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Filament::setCurrentPanel('admin');
        Filament::bootCurrentPanel();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        config(['editorial_ai.key' => null]);
        Http::preventStrayRequests();
    }

    public function test_dashboard_access_and_saved_credential_handling(): void
    {
        $this->get('/admin/projects')->assertOk()->assertSee('Platform AI settings');
        $this->get('/admin/platform-ai')->assertOk()->assertSee('Save platform settings');
        $page = Livewire::test(PlatformAi::class)->fillForm(['provider' => 'openai', 'model' => 'chosen', 'key' => 'private-fixture'])->call('save')->assertHasNoErrors();
        $this->assertSame('chosen', PlatformAiSetting::active()['model']);
        $this->assertStringNotContainsString('private-fixture', DB::table('platform_ai_settings')->value('connections'));
        $page->assertSet('data.key', '')->assertDontSee('private-fixture')->assertSee('placeholder="********"', false);
        Http::fake(['api.openai.com/*' => Http::response(['choices' => [['message' => ['content' => '{"headline":"Test","caption":"Test"}']]]])]);
        $page->call('testConnection')->assertHasNoErrors()->assertSee('placeholder="********"', false);
        $page->set('data.provider', 'gemini')->assertDontSee('placeholder="********"', false);
        Livewire::test(PlatformAi::class)->assertSet('data.key', '')->fillForm(['provider' => 'openai', 'model' => 'other', 'key' => ''])->call('save')->assertHasNoErrors();
        $this->assertSame('private-fixture', PlatformAiSetting::active()['key']);
        $this->actingAs(User::factory()->create(['role' => 'source_admin']));
        $this->get('/admin/platform-ai')->assertForbidden();
        $this->get('/admin/projects')->assertDontSee('Platform AI settings');
    }

    public function test_each_provider_handles_the_same_rewrite_and_switch_applies_to_every_project(): void
    {
        $draft = '{"headline":"Test headline","caption":"Test caption"}';
        $endpoints = [
            'openai' => 'https://api.openai.com/v1/chat/completions',
            'deepseek' => 'https://api.deepseek.com/chat/completions',
            'gemini' => 'https://generativelanguage.googleapis.com/v1beta/openai/chat/completions',
            'claude' => 'https://api.anthropic.com/v1/messages',
            'custom' => 'https://models.example.test/v1/chat/completions',
        ];
        $sent = [];
        Http::fake(function (Request $request) use ($draft, &$sent) {
            $sent[] = $request;

            return str_contains($request->url(), 'anthropic') ? Http::response(['content' => [['type' => 'text', 'text' => $draft]]]) : Http::response(['choices' => [['message' => ['content' => $draft]]]]);
        });
        foreach ($endpoints as $provider => $url) {
            Livewire::test(PlatformAi::class)->fillForm(['provider' => $provider, 'model' => 'test-model', 'key' => 'key-'.$provider, 'endpoint' => 'https://models.example.test/v1'])->call('save')->assertHasNoErrors();
            foreach (['First newsroom', 'Second newsroom'] as $context) {
                $project = new Project(['ai_settings' => ['instructions' => $context]]);
                $this->assertSame('Test headline', app(EditorialAi::class)->rewrite($project, [['response' => 'Test evidence']], ['headline' => '', 'caption' => ''])['headline']);
                $request = end($sent);
                $this->assertSame($url, $request->url());
                $this->assertSame('test-model', $request['model']);
                $this->assertStringContainsString($context, $request->body());
                $this->assertTrue($provider === 'claude' ? $request->hasHeader('x-api-key', 'key-claude') : $request->hasHeader('Authorization', 'Bearer key-'.$provider));
            }
        }
        PlatformAiSetting::activate(['provider' => 'custom', 'endpoint' => 'https://another.example.test/v1', 'model' => 'local']);
        $this->assertSame('', PlatformAiSetting::active()['key']);
        PlatformAiSetting::activate(['provider' => 'deepseek', 'model' => 'previous-account']);
        $this->assertSame('key-deepseek', PlatformAiSetting::active()['key']);
        PlatformAiSetting::activate(['provider' => 'off']);
        $this->assertNull(PlatformAiSetting::active());
    }

    public function test_candidate_can_be_tested_before_switching_and_failure_leaves_active_connection_intact(): void
    {
        PlatformAiSetting::activate(['provider' => 'openai', 'model' => 'original', 'key' => 'saved']);
        Http::fakeSequence()->push(['content' => [['type' => 'text', 'text' => '{"headline":"test","caption":"test"}']]])->pushStatus(401);
        $page = Livewire::test(PlatformAi::class)->fillForm(['provider' => 'claude', 'model' => 'candidate', 'key' => 'demo']);
        $page->call('testConnection')->assertHasNoErrors()->assertNotified('Connection test passed');
        $page->call('testConnection')->assertHasErrors('data.model');
        $this->assertSame('openai', PlatformAiSetting::active()['provider']);
        $this->assertSame('saved', PlatformAiSetting::active()['key']);
    }
}
