<?php

namespace App\Http\Controllers;

use App\Models\Budget;

class BudgetController extends TransactionController
{
    protected string $model = Budget::class;
    protected string $amountColumn = 'allocation_amount';

    protected function headerRules(): array
    {
        return [
            'cost_center_id'    => 'required|exists:cost_centers,id',
            'financial_year_id' => 'required|exists:financial_years,id',
            'quarter_id'        => 'nullable|exists:quarters,id',
            'type'              => 'required|in:income,expense',
            'fund_type'         => 'nullable|string|max:50',
            'remarks'           => 'nullable|string|max:500',
        ];
    }

    protected function extraDetailRules(): array
    {
        return [
            'details.*.demand_amount'     => 'nullable|numeric|min:0',
            'details.*.allocation_amount' => 'required|numeric|min:0',
        ];
    }
}
