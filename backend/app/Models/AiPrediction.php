<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiPrediction extends Model
{
    protected $guarded = [];

    protected $casts = ['input_snapshot' => 'array'];

    public function costCenter()
    {
        return $this->belongsTo(CostCenter::class);
    }

    public function economicCode()
    {
        return $this->belongsTo(EconomicCode::class);
    }
}
