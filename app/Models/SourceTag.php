<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SourceTag extends Model
{
    public $timestamps = false;

    protected $fillable = ['name'];
}
