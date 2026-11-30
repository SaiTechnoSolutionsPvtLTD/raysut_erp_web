<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A) Product-level duty rate and packing charge
        Schema::table('products', function (Blueprint $table) {
            if (! Schema::hasColumn('products', 'customs_duty_rate_percent')) {
                $table->decimal('customs_duty_rate_percent', 6, 3)->nullable()->default(0)->after('is_duty_free_eligible');
            }
            if (! Schema::hasColumn('products', 'packing_charge_per_carton')) {
                $table->decimal('packing_charge_per_carton', 12, 3)->nullable()->default(0)->after('customs_duty_rate_percent');
            }
        });

        // B) HS-code duty rate lookup table (optional override)
        if (! Schema::hasTable('hs_code_duty_rates')) {
            Schema::create('hs_code_duty_rates', function (Blueprint $table) {
                $table->increments('hs_rate_id');
                $table->string('hs_code', 20)->unique();
                $table->decimal('duty_rate_percent', 6, 3)->default(0);
                $table->string('description', 200)->nullable();
                $table->timestamps();
            });
        }

        // C) Per-product duty assessment items
        if (! Schema::hasTable('duty_assessment_items')) {
            Schema::create('duty_assessment_items', function (Blueprint $table) {
                $table->increments('assessment_item_id');
                $table->unsignedInteger('assessment_id');
                $table->unsignedInteger('product_id');
                $table->unsignedInteger('po_item_id')->nullable();
                $table->unsignedInteger('entered_uom_id')->nullable();
                $table->integer('entered_quantity')->default(0);
                $table->decimal('conversion_factor', 10, 4)->default(1);
                $table->integer('quantity_base')->default(0);
                $table->integer('cartons')->default(0);
                $table->integer('loose_base')->default(0);
                $table->decimal('line_cif_value', 14, 3)->default(0);
                $table->decimal('duty_rate_percent', 6, 3)->default(0);
                $table->decimal('duty_amount', 14, 3)->default(0);
                $table->string('allocation_method', 20)->default('BY_VALUE'); // BY_VALUE|BY_QTY|BY_CARTON
                $table->decimal('allocated_charges', 14, 3)->default(0);
                $table->decimal('line_landed_cost', 14, 3)->default(0);
                $table->decimal('landed_cost_per_base', 14, 6)->default(0);
                $table->decimal('landed_cost_per_carton', 14, 3)->default(0);

                $table->foreign('assessment_id')->references('assessment_id')->on('duty_assessments')->onDelete('cascade');
                $table->foreign('product_id')->references('product_id')->on('products')->onDelete('restrict');
            });
        }

        // D) Allocation method per landed cost component
        Schema::table('landed_cost_components', function (Blueprint $table) {
            if (! Schema::hasColumn('landed_cost_components', 'allocation_method')) {
                $table->string('allocation_method', 20)->default('BY_VALUE')->after('amount');
            }
            if (! Schema::hasColumn('landed_cost_components', 'is_auto_packing')) {
                $table->boolean('is_auto_packing')->default(false)->after('allocation_method');
            }
        });

        // E) is_packing_manual flag on wholesale documents
        Schema::table('wholesale_quotations', function (Blueprint $table) {
            if (! Schema::hasColumn('wholesale_quotations', 'is_packing_manual')) {
                $table->boolean('is_packing_manual')->default(false)->after('packing_vat_amount');
            }
        });
        Schema::table('sales_orders', function (Blueprint $table) {
            if (! Schema::hasColumn('sales_orders', 'is_packing_manual')) {
                $table->boolean('is_packing_manual')->default(false);
            }
        });
        Schema::table('sales_invoices', function (Blueprint $table) {
            if (! Schema::hasColumn('sales_invoices', 'is_packing_manual')) {
                $table->boolean('is_packing_manual')->default(false);
            }
        });
    }

    public function down(): void
    {
        Schema::table('sales_invoices', function (Blueprint $table) {
            $table->dropColumnIfExists('is_packing_manual');
        });
        Schema::table('sales_orders', function (Blueprint $table) {
            $table->dropColumnIfExists('is_packing_manual');
        });
        Schema::table('wholesale_quotations', function (Blueprint $table) {
            $table->dropColumnIfExists('is_packing_manual');
        });
        Schema::table('landed_cost_components', function (Blueprint $table) {
            $table->dropColumnIfExists('is_auto_packing');
            $table->dropColumnIfExists('allocation_method');
        });
        Schema::dropIfExists('duty_assessment_items');
        Schema::dropIfExists('hs_code_duty_rates');
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumnIfExists('packing_charge_per_carton');
            $table->dropColumnIfExists('customs_duty_rate_percent');
        });
    }
};
