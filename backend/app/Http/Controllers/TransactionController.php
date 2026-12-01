<?php

namespace App\Http\Controllers;

use App\Models\EconomicCode;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Shared logic for Budget, Income and Expenditure (header + detail lines + approval workflow).
 *
 * Status flow:  draft -> submitted -> approved
 *                          \-> rejected -> (edit) -> draft
 * Only draft / rejected records can be edited or deleted. Approved records are locked.
 */
abstract class TransactionController extends Controller
{
    /** @var class-string<\Illuminate\Database\Eloquent\Model> */
    protected string $model;

    /** Name of the money column inside the detail table. */
    protected string $amountColumn;

    /** Extra header validation rules (child class). */
    abstract protected function headerRules(): array;

    /** Extra detail-line fields, e.g. ['source' => 'nullable|string'] (child class). */
    protected function extraDetailRules(): array
    {
        return [];
    }

    // ------------------------------------------------------------------ read

    // GET /api/xxx?cost_center_id=&financial_year_id=&status=&month_id=&per_page=20
    public function index(Request $request)
    {
        $query = $this->model::query()
            ->with(['costCenter:id,code,name_en', 'financialYear:id,name'])
            ->withSum('details as total_amount', $this->amountColumn)
            ->latest('id');

        $this->scopeToUser($query);

        foreach (['cost_center_id', 'financial_year_id', 'quarter_id', 'month_id', 'status', 'type'] as $f) {
            if ($request->filled($f)) {
                $query->where($f, $request->input($f));
            }
        }

        return $query->paginate($request->integer('per_page', 20));
    }

    public function show(int $id)
    {
        return $this->find($id, ['costCenter', 'financialYear', 'quarter', 'details.economicCode:id,code,name_en', 'creator:id,name', 'approver:id,name']);
    }

    // ----------------------------------------------------------------- write

    public function store(Request $request)
    {
        $data = $request->validate($this->allRules());
        $this->assertOwnCostCenter($data['cost_center_id']);

        $row = DB::transaction(function () use ($data) {
            $row = $this->model::create(Arr::except($data, 'details') + [
                'status' => 'draft', 'created_by' => auth('api')->id(),
            ]);
            $this->saveLines($row, $data['details']);

            return $row;
        });

        return response()->json($this->find($row->id, ['details']), 201);
    }

    public function update(Request $request, int $id)
    {
        $row = $this->find($id);
        $this->assertEditable($row);

        $data = $request->validate($this->allRules());
        $this->assertOwnCostCenter($data['cost_center_id']);

        DB::transaction(function () use ($row, $data) {
            $row->update(Arr::except($data, 'details') + ['status' => 'draft']); // rejected -> draft again
            $row->details()->delete();
            $this->saveLines($row, $data['details']);
        });

        return $this->find($id, ['details']);
    }

    public function destroy(int $id)
    {
        $row = $this->find($id);
        if ($row->status !== 'draft') {
            return response()->json(['message' => 'Only draft records can be deleted'], 422);
        }
        $row->delete(); // detail lines are removed by the foreign key cascade

        return response()->json(['message' => 'Deleted']);
    }

    // -------------------------------------------------------------- workflow

    // POST /api/xxx/{id}/submit   (officer or admin)
    public function submit(int $id)
    {
        $row = $this->find($id);
        $this->assertEditable($row);
        $row->update(['status' => 'submitted']);

        return $row;
    }

    // POST /api/xxx/{id}/approve  (admin only)
    public function approve(int $id)
    {
        $row = $this->find($id);
        if ($row->status !== 'submitted') {
            return response()->json(['message' => 'Only submitted records can be approved'], 422);
        }
        // Maker-checker rule: the person who created a record cannot approve it.
        if ($row->created_by === auth('api')->id()) {
            return response()->json(['message' => 'You cannot approve a record you created'], 403);
        }
        $row->update(['status' => 'approved', 'approved_by' => auth('api')->id(), 'approved_at' => now()]);

        return $row;
    }

    // POST /api/xxx/{id}/reject   body: {"reason": "..."}   (admin only)
    public function reject(Request $request, int $id)
    {
        $data = $request->validate(['reason' => 'required|string|max:500']);
        $row = $this->find($id);
        if ($row->status !== 'submitted') {
            return response()->json(['message' => 'Only submitted records can be rejected'], 422);
        }
        $row->update([
            'status'  => 'rejected',
            'remarks' => trim(($row->remarks ? $row->remarks.' | ' : '').'Rejected: '.$data['reason']),
        ]);

        return $row;
    }

    // --------------------------------------------------------------- helpers

    private function allRules(): array
    {
        return $this->headerRules() + [
            'details'                      => 'required|array|min:1',
            'details.*.economic_code_id'   => 'required|distinct|exists:economic_codes,id',
            'details.*.remarks'            => 'nullable|string|max:255',
        ] + $this->extraDetailRules();
    }

    private function saveLines($row, array $lines): void
    {
        $fields = array_map(fn ($k) => str_replace('details.*.', '', $k),
            array_filter(array_keys($this->extraDetailRules()), fn ($k) => str_starts_with($k, 'details.*.')));

        foreach ($lines as $line) {
            $code = EconomicCode::findOrFail($line['economic_code_id']);
            $row->details()->create(Arr::only($line, array_merge(['economic_code_id', 'remarks'], $fields)) + [
                // copy of the code name at entry time, so old records stay correct if the code is renamed
                'economic_code_snapshot' => ['code' => $code->code, 'name' => $code->name_en, 'level' => $code->level],
            ]);
        }
    }

    private function find(int $id, array $with = [])
    {
        $query = $this->model::query()->with($with);
        $this->scopeToUser($query);

        return $query->findOrFail($id);
    }

    private function assertEditable($row): void
    {
        if (! in_array($row->status, ['draft', 'rejected'], true)) {
            abort(422, 'Only draft or rejected records can be changed');
        }
    }

    // An officer tied to a cost center only sees that cost center's records.
    private function scopeToUser($query): void
    {
        $ccId = auth('api')->user()?->cost_center_id;
        if ($ccId) {
            $query->where('cost_center_id', $ccId);
        }
    }

    private function assertOwnCostCenter(int $costCenterId): void
    {
        $ccId = auth('api')->user()?->cost_center_id;
        if ($ccId && $ccId !== $costCenterId) {
            abort(403, 'You may only use your own cost center');
        }
    }
}
