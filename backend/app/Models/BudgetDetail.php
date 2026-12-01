<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BudgetDetail extends Model
{
    protected $guarded = [];

    protected $casts = ['economic_code_snapshot' => 'array'];

    public function budget()
    {
        return $this->belongsTo(Budget::class);
    }

    public function economicCode()
    {
        return $this->belongsTo(EconomicCode::class);
    }
}
