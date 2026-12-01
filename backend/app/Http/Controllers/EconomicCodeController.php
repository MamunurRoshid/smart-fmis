<?php

namespace App\Http\Controllers;

use App\Models\EconomicCode;

class EconomicCodeController extends SetupCrudController
{
    protected string $model = EconomicCode::class;

    protected function rules(?int $id = null): array
    {
        return [
            'code'      => 'required|string|max:30|unique:economic_codes,code,'.$id,
            'name_en'   => 'required|string|max:255',
            'name_bn'   => 'nullable|string|max:255',
            'parent_id' => 'nullable|exists:economic_codes,id',
            'level'     => 'nullable|integer|min:1|max:6',
            'type'      => 'nullable|in:income,expense,both',
            'status'    => 'nullable|in:0,1',
        ];
    }

    protected function orderColumn(): string
    {
        return 'code';
    }
}
