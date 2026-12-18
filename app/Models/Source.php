<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Source extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['archive_progress' => 'array', 'configuration' => 'array', 'last_diagnostics' => 'array', 'is_enabled' => 'boolean', 'paused_by_editor' => 'boolean', 'last_checked_at' => 'datetime'];
    }

    public function getNameAttribute($value): string
    {
        return $this->attributes['editor_name'] ?? $value;
    }

    public function events(): HasMany
    {
        return $this->hasMany(SourceEvent::class)->latest('id');
    }

    public function pendingFeedCorrection(): ?SourceRequest
    {
        return SourceRequest::where('project_id', $this->project_id)
            ->where('source_id', $this->id)->where('kind', 'correction')
            ->where('status', 'pending')->whereNotNull('feed_url')
            ->where('feed_url', '!=', $this->configuration['feed_url'] ?? '')
            ->latest('id')->first();
    }

    public function pendingWebsiteCorrection(): ?SourceRequest
    {
        return SourceRequest::where('project_id', $this->project_id)
            ->where('source_id', $this->id)->where('kind', 'correction')
            ->where('status', 'pending')->whereNotNull('proposed_url')
            ->where('proposed_url', '!=', $this->url)
            ->latest('id')->first();
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }
}
