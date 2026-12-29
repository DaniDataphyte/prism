<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NedoPost extends Model
{
    public const CATEGORIES = ['pre' => 'Pre-election', 'during' => 'Election process', 'post' => 'Post-election', 'incident' => 'Incident'];

    protected $guarded = ['id'];

    protected $hidden = ['card_png', 'photo_jpeg', 'photo_id'];

    protected function casts(): array
    {
        return ['evidence_keys' => 'array', 'submission_ids' => 'array', 'published_at' => 'datetime', 'revision' => 'integer'];
    }

    public function hasMultipleEvidence(): bool
    {
        return count($this->evidence_keys ?? $this->submission_ids ?? []) > 1;
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(NedoDelivery::class);
    }
}
