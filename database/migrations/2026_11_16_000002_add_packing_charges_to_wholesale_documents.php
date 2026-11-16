<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wholesale_quotations', function (Blueprint $table) {
            $table->decimal('packing_charge', 12, 3)->default(0)->after('subtotal');
            $table->decimal('packing_vat_rate', 5, 2)->default(0)->after('packing_charge');
            $table->decimal('packing_vat_amount', 12, 3)->default(0)->after('packing_vat_rate');
        });

        Schema::table('sales_orders', function (Blueprint $table) {
            $table->decimal('packing_charge', 12, 3)->default(0)->after('subtotal');
            $table->decimal('packing_vat_rate', 5, 2)->default(0)->after('packing_charge');
            $table->decimal('packing_vat_amount', 12, 3)->default(0)->after('packing_vat_rate');
        });

        Schema::table('sales_invoices', function (Blueprint $table) {
            $table->decimal('packing_charge', 12, 3)->default(0)->after('subtotal');
            $table->decimal('packing_vat_rate', 5, 2)->default(0)->after('packing_charge');
            $table->decimal('packing_vat_amount', 12, 3)->default(0)->after('packing_vat_rate');
        });
    }

    public function down(): void
    {
        Schema::table('sales_invoices', function (Blueprint $table) {
            $table->dropColumn(['packing_charge', 'packing_vat_rate', 'packing_vat_amount']);
        });

        Schema::table('sales_orders', function (Blueprint $table) {
            $table->dropColumn(['packing_charge', 'packing_vat_rate', 'packing_vat_amount']);
        });

        Schema::table('wholesale_quotations', function (Blueprint $table) {
            $table->dropColumn(['packing_charge', 'packing_vat_rate', 'packing_vat_amount']);
        });
    }
};

