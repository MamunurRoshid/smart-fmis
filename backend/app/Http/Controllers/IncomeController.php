<?php

namespace App\Http\Controllers;

use App\Models\Income;

class IncomeController extends TransactionController
{
    protected string $model = Income::class;
    protected string $amountColumn = 'income_amount';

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
            'details.*.income_amount' => 'required|numeric|min:0',
            'details.*.source'        => 'nullable|string|max:255',
        ];
    }
}
