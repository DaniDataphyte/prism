<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Services\PublishedEntries;
use Illuminate\Http\Request;

class PublishedEntryController extends Controller
{
    public function index(Request $request, Project $project, PublishedEntries $published)
    {
        $all = $this->allEntries($request);
        $validated = $request->validate(['sort' => 'sometimes|in:review_status,publication_status', 'review_status' => 'sometimes|in:pending,approved,rejected', 'publication_status' => 'sometimes|in:published,unpublished', 'per_page' => 'sometimes|integer|min:1|max:100']);

        $query = $published->query($project, $all);
        if ($project->slug === 'security-observatory') {
            $flags = $request->validate(['election_related' => 'sometimes|in:yes,no,unclear', 'election_violence' => 'sometimes|in:yes,no,unclear']);
            foreach ($flags as $key => $value) {
                $query->where(($all ? 'working_payload' : 'published_payload').'->'.$key, $value);
            }
        }
        if (isset($validated['sort'])) {
            $query->reorder();
            if ($validated['sort'] === 'publication_status') {
                $query->orderByRaw('published_payload IS NULL');
            } else {
                $query->orderBy('status');
            }
            $query->orderBy('id');
        }

        return response()->json($query
            ->when($validated['review_status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($validated['publication_status'] ?? null, fn ($q, $status) => $q->whereNull('published_payload', 'and', $status === 'published'))
            ->paginate($validated['per_page'] ?? 50)->withQueryString()->through(fn ($entry) => $published->serialize($entry, $all, $project)))->header('Cache-Control', 'private, no-store');
    }

    private function allEntries(Request $request): bool
    {
        $all = $request->query('scope') === 'all';
        abort_if($all && ! $request->attributes->get('editorial_access'), 403);

        return $all;
    }

    public function export(Request $request, Project $project, PublishedEntries $published)
    {
        return $published->csv($project, $this->allEntries($request));
    }
}
