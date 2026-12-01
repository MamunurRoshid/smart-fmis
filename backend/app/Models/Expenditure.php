<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Expenditure extends Model
{
    protected $guarded = [];

    protected $casts = ['approved_at' => 'datetime'];

    public function costCenter()
    {
        return $this->belongsTo(CostCenter::class);
    }

    public function quarter()
    {
        return $this->belongsTo(Quarter::class);
    }

    public function financialYear()
    {
        return $this->belongsTo(FinancialYear::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function details()
    {
        return $this->hasMany(ExpenditureDetail::class);
    }
}
