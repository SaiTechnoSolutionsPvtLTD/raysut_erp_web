<?php

/**
 * Add VAT/tax capture columns to journal_lines.
 *
 * Convention:
 * Values in tax_base and tax_amount are stored as positive magnitudes;
 * a VAT line posts to the output/input VAT account with tax_amount = VAT and tax_base = taxable value;
 * a zero-rated/exempt line posts to the sales/purchase account with tax_amount = 0 and tax_base = value.
 * Reports sign them by the line's debit/credit side so reversals net out.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('journal_lines', function (Blueprint $table) {
            if (! Schema::hasColumn('journal_lines', 'tax_rate_id')) {
                $table->unsignedInteger('tax_rate_id')->nullable()->after('narration');
            }
            if (! Schema::hasColumn('journal_lines', 'tax_base')) {
                $table->decimal('tax_base', 15, 3)->nullable()->after('tax_rate_id');
            }
            if (! Schema::hasColumn('journal_lines', 'tax_amount')) {
                $table->decimal('tax_amount', 15, 3)->nullable()->after('tax_base');
            }
            if (! Schema::hasColumn('journal_lines', 'vat_type')) {
                $table->string('vat_type', 10)->nullable()->after('tax_amount');
            }
        });
    }

    public function down(): void
    {
        Schema::table('journal_lines', function (Blueprint $table) {
            $colsToDrop = [];
            foreach (['tax_rate_id', 'tax_base', 'tax_amount', 'vat_type'] as $col) {
                if (Schema::hasColumn('journal_lines', $col)) {
                    $colsToDrop[] = $col;
                }
            }
            if (! empty($colsToDrop)) {
                $table->dropColumn($colsToDrop);
            }
        });
    }
};
