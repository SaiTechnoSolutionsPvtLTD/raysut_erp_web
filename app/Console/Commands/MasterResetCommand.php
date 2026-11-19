<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use Database\Seeders\LegacyMasterDataSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class MasterResetCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'master:reset
                            {--only=* : Specific master keys to reset (e.g. products, lookups, uom, payment_terms)}
                            {--include-branches : Also reset branches, counters, and warehouses}
                            {--reset-sequences : Reset SQLite/MySQL auto-increment sequences}
                            {--seed : Run LegacyMasterDataSeeder after reset}
                            {--force : Bypass confirmation}';

    /**
     * The console command description.
     */
    protected $description = 'Safely reset legacy master data and dependent tables for a clean re-import.';

    /**
     * Protected system tables that must NEVER be truncated or dropped.
     */
    protected array $forbiddenTables = [
        'users',
        'roles',
        'permissions',
        'model_has_roles',
        'model_has_permissions',
        'role_has_permissions',
        'companies',
        'system_settings',
        'numbering_series',
        'facility_types',
        'audit_logs',
        'customers',
        'suppliers',
        'tax_vat_rates',
        'migrations',
        'sessions',
        'jobs',
        'failed_jobs',
        'cache',
        'cache_locks',
    ];

    public function handle(): int
    {
        $connection = config('database.default');
        $driver = config("database.connections.{$connection}.driver");
        $databaseName = config("database.connections.{$connection}.database");

        // Production safeguard
        if (app()->isProduction()) {
            if (! $this->option('force')) {
                $this->error('master:reset requires --force in production environment.');
                return 1;
            }
            $this->warn('APPLICATION IS IN PRODUCTION MODE!');
            $input = $this->ask("Type the full database name [{$databaseName}] to confirm reset:");
            if ($input !== $databaseName) {
                $this->error('Database name mismatch. Reset aborted.');
                return 1;
            }
        } elseif (! $this->option('force')) {
            if (!$this->confirm('Are you sure you want to reset master data? This will clear products, lookups, and dependent records.')) {
                $this->info('Operation cancelled.');
                return 0;
            }
        }

        $only = $this->option('only');
        $includeBranches = $this->option('include-branches');

        // Determine which tables to truncate based on flags
        $tablesToClear = $this->resolveTablesToClear($only, $includeBranches);

        // Filter out non-existing or forbidden tables
        $tablesToClear = array_filter($tablesToClear, function ($table) {
            return Schema::hasTable($table) && !in_array($table, $this->forbiddenTables);
        });

        // Capture before row counts
        $beforeCounts = [];
        foreach ($tablesToClear as $table) {
            $beforeCounts[$table] = DB::table($table)->count();
        }

        $this->info('Disabling foreign key constraints...');
        $this->disableForeignKeys($driver);

        try {
            // Nullify customer payment term reference before clearing payment_terms
            if (in_array('payment_terms', $tablesToClear) && Schema::hasTable('customers') && Schema::hasColumn('customers', 'payment_term_id')) {
                DB::table('customers')->update(['payment_term_id' => null]);
            }

            foreach ($tablesToClear as $table) {
                $this->line("Truncating table: {$table}...");
                DB::table($table)->delete();

                if ($this->option('reset-sequences')) {
                    $this->resetSequence($table, $driver);
                }
            }

            AuditLog::log(
                module: 'Master Data',
                action: 'DELETE',
                referenceType: 'DATABASE_RESET',
                referenceId: 'master:reset',
                description: 'Reset master data tables: ' . implode(', ', $tablesToClear),
            );

        } finally {
            $this->info('Re-enabling foreign key constraints...');
            $this->enableForeignKeys($driver);
        }

        // Capture after row counts
        $afterCounts = [];
        $summary = [];
        foreach ($tablesToClear as $table) {
            $after = DB::table($table)->count();
            $afterCounts[$table] = $after;
            $summary[] = [
                'Table' => $table,
                'Rows Before' => $beforeCounts[$table] ?? 0,
                'Rows After' => $after,
                'Cleared' => ($beforeCounts[$table] ?? 0) - $after,
            ];
        }

        $this->newLine();
        $this->info('=== Master Reset Summary ===');
        $this->table(['Table', 'Rows Before', 'Rows After', 'Cleared'], $summary);

        // Run seeder if requested
        if ($this->option('seed')) {
            $this->newLine();
            $this->info('Seeding legacy master data...');
            $this->call('db:seed', ['--class' => LegacyMasterDataSeeder::class]);
        }

        $this->info('Master data reset completed successfully.');
        return 0;
    }

    protected function resolveTablesToClear(array $only, bool $includeBranches): array
    {
        // Full ordered list from Step 0 dependency closure
        $productDependencies = [
            'stock_movements',
            'stock_ledger_entries',
            'inventory_batches',
            'duty_assessment_lines',
            'grn_items',
            'purchase_order_items',
            'retail_pos_order_items',
            'wholesale_order_items',
            'wholesale_quote_items',
            'wholesale_invoice_items',
            'delivery_note_items',
            'product_pricing_tiers',
            'uom_conversions',
            'products',
        ];

        $lookupTables = [
            'agencies',
            'product_types',
            'product_sub_groups',
            'product_groups',
            'shipping_modes',
            'delivery_terms',
            'additional_expenses',
            'product_categories',
        ];

        $paymentTermTables = [
            'payment_terms',
        ];

        $uomTables = [
            'uom',
        ];

        $branchDependencies = [
            'cashier_shifts',
            'cash_movements',
            'retail_pos_orders',
            'counters',
            'warehouses',
            'branches',
        ];

        if (empty($only)) {
            $tables = array_merge($productDependencies, $lookupTables, $paymentTermTables, $uomTables);
            if ($includeBranches) {
                $tables = array_merge($branchDependencies, $tables);
            }
            return array_unique($tables);
        }

        $selected = [];
        if (in_array('products', $only)) {
            $selected = array_merge($selected, $productDependencies);
        }
        if (in_array('lookups', $only)) {
            $selected = array_merge($selected, $lookupTables);
        }
        if (in_array('categories', $only)) {
            $selected[] = 'product_categories';
        }
        if (in_array('groups', $only)) {
            $selected[] = 'product_groups';
        }
        if (in_array('sub_groups', $only)) {
            $selected[] = 'product_sub_groups';
        }
        if (in_array('types', $only)) {
            $selected[] = 'product_types';
        }
        if (in_array('agencies', $only)) {
            $selected[] = 'agencies';
        }
        if (in_array('payment_terms', $only)) {
            $selected = array_merge($selected, $paymentTermTables);
        }
        if (in_array('uom', $only)) {
            $selected = array_merge($selected, $uomTables);
        }
        if ($includeBranches || in_array('branches', $only)) {
            $selected = array_merge($branchDependencies, $selected);
        }

        return array_unique($selected);
    }

    protected function disableForeignKeys(string $driver): void
    {
        if ($driver === 'sqlite') {
            DB::statement('PRAGMA foreign_keys = OFF;');
        } elseif ($driver === 'mysql') {
            DB::statement('SET FOREIGN_KEY_CHECKS=0;');
        }
    }

    protected function enableForeignKeys(string $driver): void
    {
        if ($driver === 'sqlite') {
            DB::statement('PRAGMA foreign_keys = ON;');
        } elseif ($driver === 'mysql') {
            DB::statement('SET FOREIGN_KEY_CHECKS=1;');
        }
    }

    protected function resetSequence(string $table, string $driver): void
    {
        if ($driver === 'sqlite') {
            if (Schema::hasTable('sqlite_sequence')) {
                DB::table('sqlite_sequence')->where('name', $table)->delete();
            }
        } elseif ($driver === 'mysql') {
            DB::statement("ALTER TABLE `{$table}` AUTO_INCREMENT = 1;");
        }
    }
}
