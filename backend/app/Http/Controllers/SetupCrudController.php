<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;

/**
 * Shared CRUD logic for the small "setup" tables
 * (cost centers, economic codes, financial years, quarters).
 * Each child controller only says which model and which validation rules.
 */
abstract class SetupCrudController extends Controller
{
    /** @var class-string<\Illuminate\Database\Eloquent\Model> */
    protected string $model;

    abstract protected function rules(?int $id = null): array;

    // GET /api/xxx?q=search&status=1&type=expense&per_page=20
    public function index(Request $request)
    {
        $query = $this->model::query()->orderBy($this->orderColumn());

        if ($request->filled('status')) {
            $query->where('status', $request->integer('status'));
        }
        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }
        if ($request->filled('q')) {
            $q = '%'.$request->q.'%';
            $query->where(fn ($w) => $w->where('name_en', 'like', $q)->orWhere('name_bn', 'like', $q));
        }

        // Dropdowns need the full list; tables can ask for pages.
        return $request->filled('per_page')
            ? $query->paginate($request->integer('per_page'))
            : $query->get();
    }

    public function show(int $id)
    {
        return $this->model::findOrFail($id);
    }

    public function store(Request $request)
    {
        $data = $request->validate($this->rules());

        return response()->json($this->model::create($data), 201);
    }

    public function update(Request $request, int $id)
    {
        $row = $this->model::findOrFail($id);
        // On update, fields are optional ("sometimes") so a partial edit is allowed.
        $rules = array_map(fn ($r) => is_string($r) ? str_replace('required', 'sometimes', $r) : $r, $this->rules($id));
        $row->update($request->validate($rules));

        return $row;
    }

    // Soft delete: we only switch status to 0, because budgets/expenditures point to these rows.
    public function destroy(int $id)
    {
        $row = $this->model::findOrFail($id);
        $row->update(['status' => 0]);

        return response()->json(['message' => 'Deactivated']);
    }

    protected function orderColumn(): string
    {
        return 'id';
    }
}
