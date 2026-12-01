<?php

namespace App\Http\Controllers;

use App\Models\FinancialYear;

class FinancialYearController extends SetupCrudController
{
    protected string $model = FinancialYear::class;

    protected function rules(?int $id = null): array
    {
        return [
            'name'       => 'required|string|max:20|unique:financial_years,name,'.$id,
            'start_date' => 'nullable|date',
            'end_date'   => 'nullable|date|after:start_date',
            'status'     => 'nullable|in:0,1',
        ];
    }

    protected function orderColumn(): string
    {
        return 'name';
    }
}
