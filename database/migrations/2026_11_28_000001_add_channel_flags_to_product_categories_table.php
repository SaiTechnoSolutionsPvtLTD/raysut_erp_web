<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_categories', function (Blueprint $table) {
            if (! Schema::hasColumn('product_categories', 'grocery_allowed')) {
                $table->boolean('grocery_allowed')->default(false)->after('is_active');
            }
            if (! Schema::hasColumn('product_categories', 'ecommerce_allowed')) {
                $table->boolean('ecommerce_allowed')->default(false)->after('grocery_allowed');
            }
        });
    }

    public function down(): void
    {
        Schema::table('product_categories', function (Blueprint $table) {
            $table->dropColumn(['grocery_allowed', 'ecommerce_allowed']);
        });
    }
};
