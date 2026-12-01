<?php

namespace App\Http\Controllers;

use App\Models\Quarter;

class QuarterController extends SetupCrudController
{
    protected string $model = Quarter::class;

    protected function rules(?int $id = null): array
    {
        return [
            'name_en'    => 'required|string|max:50',
            'name_bn'    => 'nullable|string|max:50',
            'months'     => 'nullable|array',        // e.g. [7,8,9]
            'months.*'   => 'integer|between:1,12',
            'start_date' => 'nullable|date',
            'end_date'   => 'nullable|date',
            'status'     => 'nullable|in:0,1',
        ];
    }
}
