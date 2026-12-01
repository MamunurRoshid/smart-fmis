<?php

namespace App\Http\Controllers;

use App\Models\CostCenter;

class CostCenterController extends SetupCrudController
{
    protected string $model = CostCenter::class;

    protected function rules(?int $id = null): array
    {
        return [
            'code'      => 'required|string|max:30|unique:cost_centers,code,'.$id,
            'name_en'   => 'required|string|max:255',
            'name_bn'   => 'nullable|string|max:255',
            'parent_id' => 'nullable|exists:cost_centers,id',
            'type'      => 'nullable|string|max:50',
            'status'    => 'nullable|in:0,1',
        ];
    }

    protected function orderColumn(): string
    {
        return 'code';
    }
}
