<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Quarter extends Model
{
    protected $guarded = [];

    protected $casts = ['months' => 'array'];
}
