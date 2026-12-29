<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NedoImportSetting extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['scheduled' => 'boolean', 'next_run_at' => 'datetime', 'last_success_at' => 'datetime', 'last_counts' => 'array'];
    }
}
