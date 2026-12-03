<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $hasGroceryReceivable = DB::table('account_mappings')
            ->where('module_code', 'GROCERY')
            ->where('mapping_key', 'RECEIVABLE')
            ->exists();

        if (! $hasGroceryReceivable) {
            $ecommerceReceivableAccountId = DB::table('account_mappings')
                ->where('module_code', 'ECOMMERCE')
                ->where('mapping_key', 'RECEIVABLE')
                ->value('account_id');

            $accountId = $ecommerceReceivableAccountId
                ?: DB::table('chart_of_accounts')->where('account_code', '1130')->value('account_id');

            if ($accountId) {
                $now = now();
                DB::table('account_mappings')->insert([
                    'module_code' => 'GROCERY',
                    'mapping_key' => 'RECEIVABLE',
                    'account_id' => $accountId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        DB::table('account_mappings')
            ->where('module_code', 'ECOMMERCE')
            ->delete();
    }

    public function down(): void
    {
        // Intentionally a no-op: E-Commerce shares Grocery accounting mappings.
    }
};
