<?php

namespace App\Http\Controllers;

use App\Models\NedoPost;
use App\Models\NedoSubmission;
use App\Models\Project;
use Illuminate\Http\Request;

class NedoPostController extends Controller
{
    private function published()
    {
        return NedoPost::whereIn('project_id', Project::where('slug', NedoSubmission::PROJECT)->select('id'))->whereNotNull('published_at')->select(['id', 'category', 'headline', 'caption', 'format', 'alt_text', 'location', 'time_label', 'published_at']);
    }

    private function expose(NedoPost $post): array
    {
        return ['id' => $post->id, 'category' => $post->category, 'headline' => $post->headline, 'caption' => $post->caption,
            'published_at' => $post->published_at->toIso8601String(), 'location' => $post->location, 'observation_time' => $post->time_label,
            'card_url' => $post->format === 'card' ? route('nedo.card', ['id' => $post->id]) : null, 'alt_text' => $post->alt_text];
    }

    public function index(Request $request)
    {
        $filters = $request->validate(['category' => 'sometimes|in:pre,during,post,incident', 'per_page' => 'sometimes|integer|min:1|max:100']);

        return response()->json($this->published()->when($filters['category'] ?? null, fn ($q, $category) => $q->where('category', $category))
            ->latest('published_at')->orderByDesc('id')->paginate($filters['per_page'] ?? 25)->withQueryString()->through(fn ($post) => $this->expose($post)));
    }

    public function show(int $id)
    {
        return response()->json(['data' => $this->expose($this->published()->findOrFail($id))]);
    }

    public function card(int $id)
    {
        $post = $this->published()->select('card_png')->where('format', 'card')->findOrFail($id);

        return response(base64_decode($post->card_png), 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
    }
}
