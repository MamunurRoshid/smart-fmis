<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IncomeDetail extends Model
{
    protected $guarded = [];

    protected $casts = ['economic_code_snapshot' => 'array'];

    public function income()
    {
        return $this->belongsTo(Income::class);
    }

    public function economicCode()
    {
        return $this->belongsTo(EconomicCode::class);
    }
}
