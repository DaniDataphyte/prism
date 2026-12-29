<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NedoDelivery extends Model
{
    protected $guarded = ['id'];

    public function canCancelRemotely(): bool
    {
        return filled($this->external_id) && in_array($this->status, ['accepted', 'failed', 'cancel_unconfirmed'], true)
            && in_array($this->channel_id, config('buffer.channels'), true);
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(NedoPost::class, 'nedo_post_id');
    }
}
