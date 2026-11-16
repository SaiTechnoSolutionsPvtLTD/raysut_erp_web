<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_terms', function (Blueprint $table) {
            $table->increments('payment_term_id');
            $table->string('term_code', 30)->unique();
            $table->string('term_name', 100);
            $table->unsignedSmallInteger('days');
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        // Seed default terms
        $now = now();
        $terms = [
            ['term_code' => 'CASH', 'term_name' => 'Cash on Delivery / Immediate', 'days' => 0, 'is_active' => true, 'sort_order' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['term_code' => 'NET15', 'term_name' => 'Net 15 Days', 'days' => 15, 'is_active' => true, 'sort_order' => 2, 'created_at' => $now, 'updated_at' => $now],
            ['term_code' => 'NET30', 'term_name' => 'Net 30 Days', 'days' => 30, 'is_active' => true, 'sort_order' => 3, 'created_at' => $now, 'updated_at' => $now],
            ['term_code' => 'NET45', 'term_name' => 'Net 45 Days', 'days' => 45, 'is_active' => true, 'sort_order' => 4, 'created_at' => $now, 'updated_at' => $now],
            ['term_code' => 'NET60', 'term_name' => 'Net 60 Days', 'days' => 60, 'is_active' => true, 'sort_order' => 5, 'created_at' => $now, 'updated_at' => $now],
        ];
        DB::table('payment_terms')->insert($terms);

        Schema::table('customers', function (Blueprint $table) {
            $table->unsignedInteger('payment_term_id')->nullable()->after('payment_terms_days');
            $table->foreign('payment_term_id')->references('payment_term_id')->on('payment_terms')->onDelete('set null');
        });

        // Backfill payment_term_id in customers based on payment_terms_days
        $allTerms = DB::table('payment_terms')->get();
        foreach ($allTerms as $term) {
            DB::table('customers')
                ->where('payment_terms_days', $term->days)
                ->update(['payment_term_id' => $term->payment_term_id]);
        }
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->dropForeign(['payment_term_id']);
            $table->dropColumn('payment_term_id');
        });

        Schema::dropIfExists('payment_terms');
    }
};

