<?php

namespace App\Http\Controllers;

use App\Models\Expenditure;

class ExpenditureController extends TransactionController
{
    protected string $model = Expenditure::class;
    protected string $amountColumn = 'amount';

    protected function headerRules(): array
    {
        return [
            'cost_center_id'    => 'required|exists:cost_centers,id',
            'financial_year_id' => 'required|exists:financial_years,id',
            'quarter_id'        => 'nullable|exists:quarters,id',
            'month_id'          => 'required|integer|between:1,12',
            'fund_type'         => 'nullable|string|max:50',
            'remarks'           => 'nullable|string|max:500',
        ];
    }

    protected function extraDetailRules(): array
    {
        return [
            'details.*.amount' => 'required|numeric|min:0',
        ];
    }
}
