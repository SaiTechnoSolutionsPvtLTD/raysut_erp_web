<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('account_types', function (Blueprint $table) {
            $table->id('account_type_id');
            $table->string('type_code', 20)->unique();
            $table->string('type_name', 100);
            $table->string('normal_balance', 10); // DEBIT | CREDIT
            $table->integer('sort_order')->default(0);
        });

        $types = [
            ['type_code' => 'ASSET',     'type_name' => 'Asset',     'normal_balance' => 'DEBIT',  'sort_order' => 1],
            ['type_code' => 'LIABILITY', 'type_name' => 'Liability', 'normal_balance' => 'CREDIT', 'sort_order' => 2],
            ['type_code' => 'EQUITY',    'type_name' => 'Equity',    'normal_balance' => 'CREDIT', 'sort_order' => 3],
            ['type_code' => 'INCOME',    'type_name' => 'Income',    'normal_balance' => 'CREDIT', 'sort_order' => 4],
            ['type_code' => 'EXPENSE',   'type_name' => 'Expense',   'normal_balance' => 'DEBIT',  'sort_order' => 5],
        ];

        foreach ($types as $type) {
            DB::table('account_types')->updateOrInsert(
                ['type_code' => $type['type_code']],
                $type
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('account_types');
    }
};
