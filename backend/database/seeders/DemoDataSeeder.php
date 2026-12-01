<?php

namespace Database\Seeders;

use App\Models\Budget;
use App\Models\CostCenter;
use App\Models\EconomicCode;
use App\Models\Expenditure;
use App\Models\FinancialYear;
use App\Models\Income;
use App\Models\Quarter;
use Illuminate\Database\Seeder;

/**
 * Generates 41 months of dummy data (July 2023 - November 2026) for 3 cost centers.
 * It is random but REPEATABLE: the fixed seed (mt_srand 42) gives the same numbers every run.
 * Some entries are deliberately inflated ("seeded anomalies", marked in remarks) so we can
 * later check whether the anomaly detector finds them.
 */
class DemoDataSeeder extends Seeder
{
    private const MONTHS = 41; // Jul 2023 .. Nov 2026

    // code => [base monthly amount for scale 1.0, noise fraction]
    private const EXPENSE = [
        '2101' => [300000, 0.01], // Basic Pay
        '2102' => [50000, 0.02],  // Allowances
        '2201' => [20000, 0.10],  // Utilities
        '2203' => [10000, 0.05],  // Telephone & Internet
        '2301' => [15000, 0.25],  // Office Supplies
        '2401' => [20000, 0.30],  // Building Maintenance
        '2404' => [25000, 0.20],  // Travel & DA
        '2501' => [18000, 0.40],  // Computer & Accessories
        '2601' => [22000, 0.20],  // Training & Workshop
    ];

    private const INCOME = [
        '4101' => [0, 0.0],       // Government Grant (quarterly lump sum, computed)
        '4201' => [40000, 0.25],  // Training Fees
        '4203' => [30000, 0.02],  // Rental Income
        '4204' => [5000, 0.60],   // Miscellaneous Income
    ];

    // [cost center index, month index, code, multiplier]
    private const ANOMALIES = [
        [0, 14, '2501', 6], [1, 22, '2401', 5], [2, 30, '2404', 7],
        [0, 33, '2301', 8], [1, 38, '2501', 6], [0, 20, '4204', 15],
    ];

    private array $scale = [1.0, 0.6, 0.45]; // size of each cost center

    public function run(): void
    {
        mt_srand(42);

        // Re-runnable: remove old transactions (detail rows are removed by the foreign key cascade).
        Budget::query()->delete();
        Income::query()->delete();
        Expenditure::query()->delete();

        $centers = CostCenter::orderBy('code')->take(3)->get();
        $years   = FinancialYear::orderBy('start_date')->get()->values();
        $codes   = EconomicCode::pluck('id', 'code');
        $names   = EconomicCode::get()->keyBy('code');
        $quarter = [];
        foreach (Quarter::all() as $q) {
            foreach ($q->months as $m) {
                $quarter[$m] = $q->id;
            }
        }

        $snap = fn (string $c) => ['code' => $c, 'name' => $names[$c]->name_en, 'level' => $names[$c]->level];

        foreach ($centers as $ci => $cc) {
            // ---- budgets: one per cost center per financial year (annual allocation) ----
            foreach ($years as $yi => $fy) {
                // cost center 2 is deliberately under-budgeted in the last 2 years -> overrun risk
                $factor = ($ci === 1 && $yi >= 2) ? 0.88 : 1.05;
                $budget = Budget::create([
                    'cost_center_id' => $cc->id, 'financial_year_id' => $fy->id, 'type' => 'expense',
                    'fund_type' => 'revenue', 'status' => 'approved', 'approved_at' => now(),
                    'remarks' => 'Annual allocation (demo)',
                ]);
                foreach (self::EXPENSE as $code => $cfg) {
                    $annual = 0;
                    for ($k = 0; $k < 12; $k++) {
                        $annual += $this->expected($code, $yi * 12 + $k, $ci);
                    }
                    $amount = $this->round($annual * $factor);
                    $budget->details()->create([
                        'economic_code_id' => $codes[$code], 'economic_code_snapshot' => $snap($code),
                        'demand_amount' => $amount, 'allocation_amount' => $amount,
                    ]);
                }
            }

            // ---- monthly expenditure and income ----
            for ($m = 0; $m < self::MONTHS; $m++) {
                $yi = intdiv($m, 12);
                $cal = (($m + 6) % 12) + 1; // calendar month: m=0 is July
                $base = [
                    'cost_center_id' => $cc->id, 'financial_year_id' => $years[$yi]->id,
                    'quarter_id' => $quarter[$cal], 'month_id' => $cal, 'fund_type' => 'revenue', 'status' => 'approved',
                    'approved_at' => now(),
                ];

                $exp = Expenditure::create($base + ['remarks' => 'Monthly expenditure (demo)']);
                foreach (self::EXPENSE as $code => [$b, $noise]) {
                    [$amount, $flag] = $this->actual($code, $m, $ci, $noise);
                    $exp->details()->create([
                        'economic_code_id' => $codes[$code], 'economic_code_snapshot' => $snap($code),
                        'amount' => $amount, 'remarks' => $flag,
                    ]);
                }

                $inc = Income::create($base + ['remarks' => 'Monthly income (demo)']);
                foreach (self::INCOME as $code => [$b, $noise]) {
                    if ($code === '4101') {
                        // grant arrives in July, October, January, April (start of each quarter)
                        if (! in_array($cal, [7, 10, 1, 4], true)) {
                            continue;
                        }
                        $amount = $this->round(3 * 0.85 * $this->monthlyExpenseTotal($m, $ci));
                        $flag = null;
                    } else {
                        [$amount, $flag] = $this->actual($code, $m, $ci, $noise);
                    }
                    $inc->details()->create([
                        'economic_code_id' => $codes[$code], 'economic_code_snapshot' => $snap($code),
                        'income_amount' => $amount, 'source' => 'demo', 'remarks' => $flag,
                    ]);
                }
            }
        }
    }

    // Expected (noise-free) monthly amount: base x center size x slow inflation x seasonality.
    private function expected(string $code, int $m, int $ci): float
    {
        $cfg = self::EXPENSE[$code] ?? self::INCOME[$code];
        $cal = (($m + 6) % 12) + 1;
        $value = $cfg[0] * $this->scale[$ci] * (1.008 ** $m);

        if ($code === '2101') {
            $value *= 1.05 ** intdiv($m, 12); // salary step each July
        }
        $season = match ($code) {
            '2201' => in_array($cal, [4, 5, 6]) ? 1.25 : (in_array($cal, [12, 1, 2]) ? 0.9 : 1.0), // summer power use
            '2501' => $cal === 6 ? 2.0 : ($cal === 5 ? 1.3 : 1.0),                                  // year-end purchases
            '2601' => in_array($cal, [9, 10, 11, 3]) ? 1.4 : 0.8,                                   // training season
            '2404' => in_array($cal, [11, 12]) ? 1.3 : 1.0,
            default => 1.0,
        };

        return $value * $season;
    }

    private function monthlyExpenseTotal(int $m, int $ci): float
    {
        return array_sum(array_map(fn ($c) => $this->expected($c, $m, $ci), array_keys(self::EXPENSE)));
    }

    // Expected amount + random noise, or an inflated value if this entry is a seeded anomaly.
    private function actual(string $code, int $m, int $ci, float $noise): array
    {
        $value = $this->expected($code, $m, $ci) * (1 + $noise * (mt_rand() / mt_getrandmax() * 2 - 1));
        $flag = null;
        foreach (self::ANOMALIES as [$aci, $am, $acode, $mult]) {
            if ($aci === $ci && $am === $m && $acode === $code) {
                $value *= $mult;
                $flag = 'seeded-anomaly';
            }
        }

        return [$this->round($value), $flag];
    }

    private function round(float $v): float
    {
        return round($v / 100) * 100;
    }
}
