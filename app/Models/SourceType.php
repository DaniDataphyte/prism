<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SourceType extends Model
{
    public $timestamps = false;

    protected $fillable = ['name'];
}
