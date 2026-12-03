<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fiscal_periods', function (Blueprint $table) {
            $table->id('fiscal_period_id');
            $table->unsignedBigInteger('fiscal_year_id');
            $table->string('period_name', 50);
            $table->date('start_date');
            $table->date('end_date');
            $table->string('status', 20)->default('OPEN'); // OPEN | CLOSED
            $table->timestamps();

            $table->foreign('fiscal_year_id')
                ->references('fiscal_year_id')
                ->on('fiscal_years')
                ->cascadeOnDelete();
        });

        // Seed one fiscal year 01-Jan-2026 to 31-Dec-2026 with 12 monthly periods, status OPEN (idempotent)
        $now = now();
        $year = DB::table('fiscal_years')->where('year_name', 'FY 2026')->first();
        if (! $year) {
            $yearId = DB::table('fiscal_years')->insertGetId([
                'year_name' => 'FY 2026',
                'start_date' => '2026-01-01',
                'end_date' => '2026-12-31',
                'status' => 'OPEN',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } else {
            $yearId = $year->fiscal_year_id;
        }

        $months = [
            ['name' => 'January 2026',   'start' => '2026-01-01', 'end' => '2026-01-31'],
            ['name' => 'February 2026',  'start' => '2026-02-01', 'end' => '2026-02-28'],
            ['name' => 'March 2026',     'start' => '2026-03-01', 'end' => '2026-03-31'],
            ['name' => 'April 2026',     'start' => '2026-04-01', 'end' => '2026-04-30'],
            ['name' => 'May 2026',       'start' => '2026-05-01', 'end' => '2026-05-31'],
            ['name' => 'June 2026',      'start' => '2026-06-01', 'end' => '2026-06-30'],
            ['name' => 'July 2026',      'start' => '2026-07-01', 'end' => '2026-07-31'],
            ['name' => 'August 2026',    'start' => '2026-08-01', 'end' => '2026-08-31'],
            ['name' => 'September 2026', 'start' => '2026-09-01', 'end' => '2026-09-30'],
            ['name' => 'October 2026',   'start' => '2026-10-01', 'end' => '2026-10-31'],
            ['name' => 'November 2026',  'start' => '2026-11-01', 'end' => '2026-11-30'],
            ['name' => 'December 2026',  'start' => '2026-12-01', 'end' => '2026-12-31'],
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
        Schema::dropIfExists('fiscal_periods');
    }
};
