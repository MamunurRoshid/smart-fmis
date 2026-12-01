<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EconomicCode extends Model
{
    protected $guarded = [];

    public function parent()
    {
        return $this->belongsTo(EconomicCode::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(EconomicCode::class, 'parent_id');
    }
}
