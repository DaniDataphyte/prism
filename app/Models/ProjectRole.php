<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProjectRole extends Model
{
    public const PERMISSIONS = [
        'review' => 'Edit and review entries',
        'publish' => 'Review, publish and withdraw entries',
        'report' => 'Write project reports and report source problems',
        'sources' => 'Manage sources and submit reports',
        'collection' => 'Manage collection, schedules and retries',
        'export' => 'Download project CSV files',
    ];

    protected $fillable = ['name', 'permissions'];

    protected $casts = ['permissions' => 'array'];
}
