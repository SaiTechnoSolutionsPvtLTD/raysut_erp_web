<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE customers MODIFY customer_type ENUM('RETAIL', 'WHOLESALE', 'DUTY_FREE', 'CORPORATE') NOT NULL DEFAULT 'WHOLESALE'");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            DB::statement("UPDATE customers SET customer_type = 'WHOLESALE' WHERE customer_type = 'DUTY_FREE'");
            DB::statement("ALTER TABLE customers MODIFY customer_type ENUM('RETAIL', 'WHOLESALE') NOT NULL DEFAULT 'WHOLESALE'");
        }
    }
};
