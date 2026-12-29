<?php

namespace App\Models;

use App\Services\IncidentAssessment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Entry extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['ai_assessment' => 'array', 'report_evidence' => 'array', 'published_evidence' => 'array', 'incident_assessment' => 'array', 'raw_payload' => 'array', 'working_payload' => 'array', 'published_payload' => 'array', 'article_published_at' => 'datetime', 'collected_at' => 'datetime', 'reviewed_at' => 'datetime', 'published_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $entry) {
            if ($entry->isDirty('raw_payload') && $entry->project?->slug === 'security-observatory') {
                $entry->ai_assessment = null;
                app(IncidentAssessment::class)->apply($entry);
            }
        });
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(Source::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(ReviewEvent::class)->latest('id');
    }
}
