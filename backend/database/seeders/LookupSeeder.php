<?php

namespace Database\Seeders;

use App\Models\CostCenter;
use App\Models\FinancialYear;
use App\Models\Quarter;
use Illuminate\Database\Seeder;

// Cost centers, financial years (Bangladesh fiscal year: July-June) and quarters.
class LookupSeeder extends Seeder
{
    public function run(): void
    {
        $centers = [
            ['code' => 'CC-001', 'name_en' => 'Head Office',    'name_bn' => 'প্রধান কার্যালয়',   'type' => 'directorate'],
            ['code' => 'CC-002', 'name_en' => 'Training Wing',  'name_bn' => 'প্রশিক্ষণ উইং',    'type' => 'wing'],
            ['code' => 'CC-003', 'name_en' => 'Research Wing',  'name_bn' => 'গবেষণা উইং',      'type' => 'wing'],
        ];
        foreach ($centers as $c) {
            CostCenter::updateOrCreate(['code' => $c['code']], $c + ['status' => 1]);
        }

        // 2026-27 is the "current" year (data is loaded only up to November 2026).
        foreach ([2023, 2024, 2025, 2026] as $startYear) {
            $name = $startYear.'-'.substr((string) ($startYear + 1), 2);
            FinancialYear::updateOrCreate(['name' => $name], [
                'start_date' => $startYear.'-07-01',
                'end_date'   => ($startYear + 1).'-06-30',
                'status'     => 1,
            ]);
        }

        $quarters = [
            ['name_en' => 'Quarter 1', 'name_bn' => 'প্রথম ত্রৈমাসিক',     'months' => [7, 8, 9]],
            ['name_en' => 'Quarter 2', 'name_bn' => 'দ্বিতীয় ত্রৈমাসিক', 'months' => [10, 11, 12]],
            ['name_en' => 'Quarter 3', 'name_bn' => 'তৃতীয় ত্রৈমাসিক',   'months' => [1, 2, 3]],
            ['name_en' => 'Quarter 4', 'name_bn' => 'চতুর্থ ত্রৈমাসিক',   'months' => [4, 5, 6]],
        ];
        foreach ($quarters as $q) {
            Quarter::updateOrCreate(['name_en' => $q['name_en']], $q + ['status' => 1]);
        }
    }
}
