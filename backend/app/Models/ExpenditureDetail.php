<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ExpenditureDetail extends Model
{
    protected $guarded = [];

    protected $casts = ['economic_code_snapshot' => 'array'];

    public function expenditure()
    {
        return $this->belongsTo(Expenditure::class);
    }

    public function economicCode()
    {
        return $this->belongsTo(EconomicCode::class);
    }
}
