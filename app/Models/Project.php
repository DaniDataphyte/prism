<?php

namespace App\Models;

use App\Services\CollectionSettings;
use Filament\Models\Contracts\HasAvatar;
use Filament\Models\Contracts\HasCurrentTenantLabel;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends Model implements HasAvatar, HasCurrentTenantLabel
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['collection_keywords' => 'array', 'ai_settings' => 'array', 'reporting' => 'array', 'collection_starts_at' => 'datetime', 'next_collection_at' => 'datetime', 'coverage_ends_at' => 'datetime', 'collection_deadline' => 'datetime', 'topics' => 'array', 'fields' => 'array', 'field_schema' => 'array', 'starts_on' => 'datetime', 'is_active' => 'boolean'];
    }

    public function getRefreshMinutesAttribute($value): int
    {
        return CollectionSettings::interval() ?? (int) $value;
    }

    public function getFilamentAvatarUrl(): string
    {
        $icon = match ($this->slug) {
            'security-observatory' => 'shield',
            'election-issues-2027' => 'news',
            default => 'folder',
        };

        return asset("images/workspaces/{$icon}.svg");
    }

    public function getCurrentTenantLabel(): string
    {
        return 'Project workspace';
    }

    public function apiCredentials(): HasMany
    {
        return $this->hasMany(ApiCredential::class);
    }

    public function sourceRequests(): HasMany
    {
        return $this->hasMany(SourceRequest::class);
    }

    public function sources(): HasMany
    {
        return $this->hasMany(Source::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(Entry::class);
    }

    public function runs(): HasMany
    {
        return $this->hasMany(CollectionRun::class);
    }
}
