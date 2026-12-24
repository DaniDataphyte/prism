<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class LibrarySource extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['draft' => 'array', 'certified' => 'array', 'test_result' => 'array', 'certified_at' => 'datetime'];

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(SourceTag::class, 'library_source_tag');
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(SourceType::class, 'source_type_id');
    }
}
