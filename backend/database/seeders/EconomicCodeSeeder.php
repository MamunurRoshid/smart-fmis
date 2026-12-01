<?php

namespace Database\Seeders;

use App\Models\EconomicCode;
use Illuminate\Database\Seeder;

// Chart of accounts. Two level-1 roots (Expenditure / Income), taken from the structure of the
// DAE FMIS seed file. Level-2 codes below them are the codes used for entries and for the AI classifier.
class EconomicCodeSeeder extends Seeder
{
    public function run(): void
    {
        $roots = [
            ['code' => '2000', 'name_en' => 'Expenditure', 'name_bn' => 'ব্যয়', 'type' => 'expense'],
            ['code' => '4000', 'name_en' => 'Income',      'name_bn' => 'আয়',   'type' => 'income'],
        ];
        $rootId = [];
        foreach ($roots as $r) {
            $row = EconomicCode::updateOrCreate(['code' => $r['code']], $r + ['level' => 1, 'status' => 1]);
            $rootId[$r['type']] = $row->id;
        }

        $codes = [
            // expense
            ['2101', 'Basic Pay',                      'মৌলিক বেতন',                   'expense'],
            ['2102', 'Allowances',                     'ভাতা',                         'expense'],
            ['2103', 'Overtime Pay',                   'ওভারটাইম বেতন',                 'expense'],
            ['2201', 'Utilities (Power/Gas/Water)',    'বিদ্যুৎ, গ্যাস ও পানি',          'expense'],
            ['2202', 'Fuel & Lubricants',              'জ্বালানি ও লুব্রিকেন্ট',         'expense'],
            ['2203', 'Telephone & Internet',           'টেলিফোন ও ইন্টারনেট',            'expense'],
            ['2204', 'Postage & Courier',              'ডাক ও কুরিয়ার',                'expense'],
            ['2301', 'Office Supplies & Stationery',   'অফিস সামগ্রী ও স্টেশনারি',       'expense'],
            ['2302', 'Printing & Publications',        'মুদ্রণ ও প্রকাশনা',              'expense'],
            ['2303', 'Library Books',                  'গ্রন্থাগার বই',                 'expense'],
            ['2401', 'Building Maintenance & Repair',  'ভবন মেরামত ও রক্ষণাবেক্ষণ',     'expense'],
            ['2402', 'Equipment Maintenance',          'যন্ত্রপাতি মেরামত',              'expense'],
            ['2403', 'Transportation Services',        'পরিবহন সেবা',                  'expense'],
            ['2404', 'Travel & Daily Allowance',       'ভ্রমণ ভাতা ও দৈনিক ভাতা',       'expense'],
            ['2501', 'Computer & Accessories',         'কম্পিউটার ও আনুষঙ্গিক',          'expense'],
            ['2502', 'Office Furniture',               'অফিস আসবাবপত্র',               'expense'],
            ['2503', 'Vehicle Purchase',               'যানবাহন ক্রয়',                 'expense'],
            ['2504', 'Lab Equipment',                  'ল্যাব যন্ত্রপাতি',               'expense'],
            ['2601', 'Training & Workshop',            'প্রশিক্ষণ ও কর্মশালা',           'expense'],
            ['2602', 'Seminar & Conference',           'সেমিনার ও সম্মেলন',             'expense'],
            ['2603', 'Consultancy Service',            'পরামর্শ সেবা',                  'expense'],
            ['2604', 'Research & Survey',              'গবেষণা ও জরিপ',                 'expense'],
            ['2701', 'Contingencies',                  'আনুষঙ্গিক খরচ',                 'expense'],
            // income
            ['4101', 'Government Grant',               'সরকারি অনুদান',                 'income'],
            ['4102', 'Project Allocation',             'প্রকল্প বরাদ্দ',                'income'],
            ['4201', 'Training Fees',                  'প্রশিক্ষণ ফি',                  'income'],
            ['4202', 'Service Charges',                'সার্ভিস চার্জ',                 'income'],
            ['4203', 'Rental Income',                  'ভাড়া আয়',                     'income'],
            ['4204', 'Miscellaneous Income',           'বিবিধ আয়',                     'income'],
        ];

        foreach ($codes as [$code, $en, $bn, $type]) {
            EconomicCode::updateOrCreate(['code' => $code], [
                'name_en'   => $en,
                'name_bn'   => $bn,
                'type'      => $type,
                'level'     => 2,
                'parent_id' => $rootId[$type],
                'status'    => 1,
            ]);
        }
    }
}
