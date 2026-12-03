<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        $year = DB::table('fiscal_years')->where('year_name', 'FY 2027')->first();

        if (! $year) {
            $yearId = DB::table('fiscal_years')->insertGetId([
                'year_name' => 'FY 2027',
                'start_date' => '2027-01-01',
                'end_date' => '2027-12-31',
                'status' => 'OPEN',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            $yearId = $year->fiscal_year_id;
        }

        $months = [
            ['name' => 'January 2027',   'start' => '2027-01-01', 'end' => '2027-01-31'],
            ['name' => 'February 2027',  'start' => '2027-02-01', 'end' => '2027-02-28'],
            ['name' => 'March 2027',     'start' => '2027-03-01', 'end' => '2027-03-31'],
            ['name' => 'April 2027',     'start' => '2027-04-01', 'end' => '2027-04-30'],
            ['name' => 'May 2027',       'start' => '2027-05-01', 'end' => '2027-05-31'],
            ['name' => 'June 2027',      'start' => '2027-06-01', 'end' => '2027-06-30'],
            ['name' => 'July 2027',      'start' => '2027-07-01', 'end' => '2027-07-31'],
            ['name' => 'August 2027',    'start' => '2027-08-01', 'end' => '2027-08-31'],
            ['name' => 'September 2027', 'start' => '2027-09-01', 'end' => '2027-09-30'],
            ['name' => 'October 2027',   'start' => '2027-10-01', 'end' => '2027-10-31'],
            ['name' => 'November 2027',  'start' => '2027-11-01', 'end' => '2027-11-30'],
            ['name' => 'December 2027',  'start' => '2027-12-01', 'end' => '2027-12-31'],
        ];

        foreach ($months as $m) {
            DB::table('fiscal_periods')->updateOrInsert(
                [
                    'fiscal_year_id' => $yearId,
                    'period_name' => $m['name'],
                ],
                [
                    'start_date' => $m['start'],
                    'end_date' => $m['end'],
                    'status' => 'OPEN',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]
            );
        }
    }

    public function down(): void
    {
        $year = DB::table('fiscal_years')->where('year_name', 'FY 2027')->first();
        if ($year) {
            DB::table('fiscal_periods')->where('fiscal_year_id', $year->fiscal_year_id)->delete();
            DB::table('fiscal_years')->where('fiscal_year_id', $year->fiscal_year_id)->delete();
        }
    }
};
