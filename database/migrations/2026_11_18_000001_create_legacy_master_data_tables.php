<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. product_groups
        if (!Schema::hasTable('product_groups')) {
            Schema::create('product_groups', function (Blueprint $table) {
                $table->increments('group_id');
                $table->string('group_code', 50)->unique();
                $table->string('group_name', 255);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        // 2. product_sub_groups
        if (!Schema::hasTable('product_sub_groups')) {
            Schema::create('product_sub_groups', function (Blueprint $table) {
                $table->increments('sub_group_id');
                $table->string('sub_group_code', 50)->unique();
                $table->string('sub_group_name', 255);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        // 3. product_types
        if (!Schema::hasTable('product_types')) {
            Schema::create('product_types', function (Blueprint $table) {
                $table->increments('product_type_id');
                $table->string('type_code', 50)->unique();
                $table->string('type_name', 255);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        // 4. agencies
        if (!Schema::hasTable('agencies')) {
            Schema::create('agencies', function (Blueprint $table) {
                $table->increments('agency_id');
                $table->string('agency_code', 50)->unique();
                $table->string('agency_name', 255);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        // 5. shipping_modes
        if (!Schema::hasTable('shipping_modes')) {
            Schema::create('shipping_modes', function (Blueprint $table) {
                $table->increments('shipping_mode_id');
                $table->string('mode_code', 50)->unique();
                $table->string('mode_name', 255);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        // 6. delivery_terms
        if (!Schema::hasTable('delivery_terms')) {
            Schema::create('delivery_terms', function (Blueprint $table) {
                $table->increments('delivery_term_id');
                $table->string('term_code', 50)->unique();
                $table->string('term_name', 255);
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        // 7. additional_expenses
        if (!Schema::hasTable('additional_expenses')) {
            Schema::create('additional_expenses', function (Blueprint $table) {
                $table->increments('expense_id');
                $table->string('expense_code', 50)->unique();
                $table->string('description', 255);
                $table->boolean('is_percentage')->default(false);
                $table->boolean('is_reversal')->default(false);
                $table->boolean('is_gross')->default(false);
                $table->boolean('total_before')->default(false);
                $table->boolean('total_after')->default(false);
                $table->string('gl_code', 50)->nullable();
                $table->boolean('is_distributed')->default(false);
                $table->boolean('is_sales')->default(false);
                $table->decimal('percent_value', 8, 3)->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
            });
        }

        // 8. Extend product_categories
        Schema::table('product_categories', function (Blueprint $table) {
            if (!Schema::hasColumn('product_categories', 'category_code')) {
                $table->string('category_code', 50)->nullable()->unique()->after('category_id');
            }
            if (!Schema::hasColumn('product_categories', 'inv_gl_code')) {
                $table->string('inv_gl_code', 20)->nullable()->after('category_name');
            }
            if (!Schema::hasColumn('product_categories', 'cons_gl_code')) {
                $table->string('cons_gl_code', 20)->nullable()->after('inv_gl_code');
            }
            if (!Schema::hasColumn('product_categories', 'cost_gl_code')) {
                $table->string('cost_gl_code', 20)->nullable()->after('cons_gl_code');
            }
            if (!Schema::hasColumn('product_categories', 'sales_gl_code')) {
                $table->string('sales_gl_code', 20)->nullable()->after('cost_gl_code');
            }
            if (!Schema::hasColumn('product_categories', 'tax_code')) {
                $table->string('tax_code', 20)->nullable()->after('sales_gl_code');
            }
            if (!Schema::hasColumn('product_categories', 'service_charge_pos_rate')) {
                $table->decimal('service_charge_pos_rate', 8, 4)->nullable()->after('tax_code');
            }
            if (!Schema::hasColumn('product_categories', 'service_charge_ontrade_rate')) {
                $table->decimal('service_charge_ontrade_rate', 8, 4)->nullable()->after('service_charge_pos_rate');
            }
            if (!Schema::hasColumn('product_categories', 'stamp_charge_item_code')) {
                $table->string('stamp_charge_item_code', 20)->nullable()->after('service_charge_ontrade_rate');
            }
            if (!Schema::hasColumn('product_categories', 'is_active')) {
                $table->boolean('is_active')->default(true)->after('stamp_charge_item_code');
            }
        });

        // 9. Extend products
        Schema::table('products', function (Blueprint $table) {
            if (!Schema::hasColumn('products', 'group_id')) {
                $table->unsignedInteger('group_id')->nullable()->after('brand_id');
                $table->foreign('group_id')->references('group_id')->on('product_groups')->nullOnDelete();
            }
            if (!Schema::hasColumn('products', 'sub_group_id')) {
                $table->unsignedInteger('sub_group_id')->nullable()->after('group_id');
                $table->foreign('sub_group_id')->references('sub_group_id')->on('product_sub_groups')->nullOnDelete();
            }
            if (!Schema::hasColumn('products', 'product_type_id')) {
                $table->unsignedInteger('product_type_id')->nullable()->after('sub_group_id');
                $table->foreign('product_type_id')->references('product_type_id')->on('product_types')->nullOnDelete();
            }
            if (!Schema::hasColumn('products', 'agency_id')) {
                $table->unsignedInteger('agency_id')->nullable()->after('product_type_id');
                $table->foreign('agency_id')->references('agency_id')->on('agencies')->nullOnDelete();
            }
            if (!Schema::hasColumn('products', 'default_uom_id')) {
                $table->unsignedInteger('default_uom_id')->nullable()->after('base_uom_id');
                $table->foreign('default_uom_id')->references('uom_id')->on('uom')->nullOnDelete();
            }
            if (!Schema::hasColumn('products', 'alt_name')) {
                $table->string('alt_name', 200)->nullable()->after('product_name');
            }
            if (!Schema::hasColumn('products', 'origin_country_code')) {
                $table->string('origin_country_code', 10)->nullable()->after('pack_size');
            }
            if (!Schema::hasColumn('products', 'is_stock_item')) {
                $table->boolean('is_stock_item')->default(true)->after('is_duty_free_eligible');
            }
            if (!Schema::hasColumn('products', 'has_expiry')) {
                $table->boolean('has_expiry')->default(false)->after('is_stock_item');
            }
            if (!Schema::hasColumn('products', 'legacy_meta')) {
                $table->json('legacy_meta')->nullable()->after('is_active');
            }
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropForeign(['group_id']);
            $table->dropForeign(['sub_group_id']);
            $table->dropForeign(['product_type_id']);
            $table->dropForeign(['agency_id']);
            $table->dropForeign(['default_uom_id']);
            $table->dropColumn([
                'group_id',
                'sub_group_id',
                'product_type_id',
                'agency_id',
                'default_uom_id',
                'alt_name',
                'origin_country_code',
                'is_stock_item',
                'has_expiry',
                'legacy_meta',
            ]);
        });

        Schema::table('product_categories', function (Blueprint $table) {
            $table->dropColumn([
                'category_code',
                'inv_gl_code',
                'cons_gl_code',
                'cost_gl_code',
                'sales_gl_code',
                'tax_code',
                'service_charge_pos_rate',
                'service_charge_ontrade_rate',
                'stamp_charge_item_code',
                'is_active',
            ]);
        });

        Schema::dropIfExists('additional_expenses');
        Schema::dropIfExists('delivery_terms');
        Schema::dropIfExists('shipping_modes');
        Schema::dropIfExists('agencies');
        Schema::dropIfExists('product_types');
        Schema::dropIfExists('product_sub_groups');
        Schema::dropIfExists('product_groups');
    }
};
