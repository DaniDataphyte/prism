<?php

namespace App\Services;

use App\Models\LibrarySource;
use App\Models\Project;
use App\Models\Source;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class SourceLibrary
{
    public const KEYS = ['script', 'script_hash', 'url', 'adapter', 'feed_url', 'listing_urls', 'body_selectors', 'link_selector', 'article_url_pattern', 'fallbacks', 'min_feed_body_chars', 'asset_hosts'];

    public function configuration(array $profile, array $projectConfig): array
    {
        $config = $profile + Arr::except($projectConfig, self::KEYS);
        // Older manifests use one selector for live and archived listings.
        if (! empty($projectConfig['archive_urls']) || ! empty($projectConfig['archive_days'])) {
            $config['archive_link_selector'] ??= $projectConfig['link_selector'] ?? 'h1 a[href], h2 a[href], h3 a[href]';
        }
        $urls = array_filter([$profile['url'], $profile['feed_url'] ?? null, ...($profile['listing_urls'] ?? []), ...($config['archive_urls'] ?? []), ...array_merge([], ...array_column($config['archive_days'] ?? [], 'pages'))]);
        $config['allowed_hosts'] = array_values(array_unique(array_map(fn ($url) => parse_url($url, PHP_URL_HOST), $urls)));

        return $config;
    }

    public function profile(array $profile): array
    {
        $data = Validator::make($profile, [
            'script' => ['nullable', 'regex:/^[a-z][a-z0-9_]{1,80}$/'], 'url' => 'required|url:https|max:2048', 'adapter' => 'required|in:rss,feed_content,html,browser', 'feed_url' => 'nullable|url:https|max:2048',
            'listing_urls' => 'sometimes|array|max:3', 'listing_urls.*' => 'url:https', 'body_selectors' => 'sometimes|array', 'body_selectors.*' => 'string|max:500',
            'link_selector' => 'nullable|string|max:500', 'article_url_pattern' => 'nullable|string|max:500', 'fallbacks' => 'sometimes|array|max:3', 'fallbacks.*' => 'in:rss,feed_content,html,browser',
            'asset_hosts' => 'sometimes|array|max:20', 'asset_hosts.*' => 'regex:/^[a-z0-9.-]+$/', 'min_feed_body_chars' => 'sometimes|integer|min:100|max:10000',
        ])->validate();
        if (array_intersect(['rss', 'feed_content'], [$data['adapter'], ...($data['fallbacks'] ?? [])]) && empty($data['feed_url'])) {
            throw ValidationException::withMessages(['profile' => 'A feed URL is required for this collection method.']);
        }
        if (! empty($data['script'])) {
            $file = base_path('scraper/sources/'.$data['script'].'.py');
            if (! is_file($file)) {
                throw ValidationException::withMessages(['profile' => 'Deploy this versioned collector script before testing.']);
            }
            $data['script_hash'] = hash_file('sha256', $file);
        }

        return $data;
    }

    private function fingerprint(array $config): string
    {
        ksort($config);

        return hash('sha256', json_encode($config, JSON_THROW_ON_ERROR).hash_file('sha256', base_path('scraper/worker.py')).hash_file('sha256', base_path('scraper/browser_fetcher.py')));
    }

    public function test(LibrarySource $item, User $user): void
    {
        abort_unless($user->canCertifySources(), 403);
        $profile = $this->profile($item->draft);
        $hash = $this->fingerprint($profile);
        $sample = new Source(['configuration' => $this->configuration($profile, ['limit' => 1, 'keywords' => []])]);
        $sample->setRelation('project', new Project(['starts_on' => '1970-01-01']));
        try {
            $result = app(ScraperRunner::class)->run($sample);
            $article = $result['items'][0] ?? [];
            $passed = empty($result['errors']) && filled($article['title'] ?? null) && filled($article['source_url'] ?? null) && filled($article['published_at'] ?? null) && filled($article['body'] ?? null);
            $audit = ['passed' => $passed, 'sample' => Arr::only($article, ['title', 'source_url', 'published_at', 'body']), 'errors' => $result['errors'] ?? []];
        } catch (\Throwable $e) {
            $audit = ['passed' => false, 'errors' => [$e->getMessage()]];
        }
        DB::transaction(function () use ($item, $audit, $hash, $user) {
            $row = LibrarySource::lockForUpdate()->findOrFail($item->id);
            abort_unless($hash === $this->fingerprint($this->profile($row->draft)), 409);
            $row->update(['test_result' => $audit + ['hash' => $hash, 'tested_by' => $user->id, 'tested_at' => now()->toISOString()]]);
        });
    }

    public function certify(LibrarySource $item, User $user, string $inspectedHash): void
    {
        abort_unless($user->canCertifySources(), 403);
        DB::transaction(function () use ($item, $user, $inspectedHash) {
            $row = LibrarySource::lockForUpdate()->findOrFail($item->id);
            $profile = $this->profile($row->draft);
            $hash = $this->fingerprint($profile);
            abort_unless(($row->test_result['passed'] ?? false) && $hash === $inspectedHash && $hash === $row->test_result['hash'], 409, 'Test this version and inspect the sample first.');
            DB::table('source_certifications')->insert(['library_source_id' => $row->id, 'certified_by' => $user->id, 'version' => $hash, 'configuration' => json_encode($profile, JSON_THROW_ON_ERROR), 'test_result' => json_encode($row->test_result, JSON_THROW_ON_ERROR), 'certified_at' => now()]);
            $row->update(['certified' => $profile, 'status' => 'active', 'version' => $hash, 'certified_by' => $user->id, 'certified_at' => now(), 'feedback' => null]);
            foreach (Source::whereLibrarySourceId($row->id)->lockForUpdate()->get() as $source) {
                $source->update(['url' => $profile['url'], 'configuration' => $this->configuration($profile, $source->configuration), 'archive_progress' => null]);
            }
        });
    }

    public function attach(LibrarySource $item, Project $project, User $user): void
    {
        abort_unless($user->canCertifySources() && $user->canAccessTenant($project), 403);
        DB::transaction(function () use ($item, $project) {
            $row = LibrarySource::lockForUpdate()->findOrFail($item->id);
            abort_unless($row->certified && ! $row->suspended, 422, 'Select a certified active source.');
            $definition = DB::table('project_definitions')->where('project_id', $project->id)->latest('id')->value('definition');
            $config = $this->configuration($row->certified, ['keywords' => json_decode($definition ?? '{}', true)['keywords'] ?? [], 'starts_on' => $project->starts_on->toDateString()]);
            $source = $project->sources()->firstOrNew(['slug' => $row->slug]);
            $source->fill(['library_selected' => true, 'library_source_id' => $row->id, 'name' => $row->name, 'url' => $row->certified['url'], 'configuration' => $this->configuration($row->certified, $source->configuration ?? $config)]);
            if (! $source->exists) {
                $source->fill(['health' => 'sample-verified', 'is_enabled' => true]);
            }
            $source->save();
        });
    }
}
