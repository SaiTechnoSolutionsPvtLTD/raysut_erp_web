<?php

namespace Database\Seeders;

use App\Imports\MasterData\BaseMasterImport;
use App\Models\Product;
use App\Models\UomConversion;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class LegacyMasterDataSeeder extends Seeder
{
    /**
     * Run the legacy master data seeder.
     */
    public function run(): void
    {
        $baseDir = database_path('seeders/data/legacy');

        $pipeline = [
            'uom' => ['file' => 'units.xlsx', 'label' => 'Units of Measure'],
            'categories' => ['file' => 'categories.xlsx', 'label' => 'Product Categories'],
            'groups' => ['file' => 'groups.xlsx', 'label' => 'Product Groups'],
            'sub_groups' => ['file' => 'sub_groups.xlsx', 'label' => 'Product Sub-Groups'],
            'types' => ['file' => 'types.xlsx', 'label' => 'Product Types'],
            'agencies' => ['file' => 'agencies.xlsx', 'label' => 'Agencies'],
            'payment_terms' => ['file' => 'payment_terms.xlsx', 'label' => 'Payment Terms'],
            'shipping_modes' => ['file' => 'shipping_modes.xlsx', 'label' => 'Shipping Modes'],
            'delivery_terms' => ['file' => 'delivery_master.xlsx', 'label' => 'Delivery Terms'],
            'additional_expenses' => ['file' => 'additional_expenses.xlsx', 'label' => 'Additional Expenses'],
            'branches' => ['file' => 'branches.xlsx', 'label' => 'Branches'],
            'products' => ['file' => 'items.xlsx', 'label' => 'Products (Items)'],
        ];

        // Check required files first
        foreach ($pipeline as $key => $meta) {
            $path = $baseDir . DIRECTORY_SEPARATOR . $meta['file'];
            if (!File::exists($path)) {
                throw new \RuntimeException("Required legacy data file not found: {$path}");
            }
        }

        $results = [];

        if ($this->command) {
            $this->command->info("Starting Legacy Master Data Import from {$baseDir}...");
        }

        foreach ($pipeline as $key => $meta) {
            $filePath = $baseDir . DIRECTORY_SEPARATOR . $meta['file'];

            if ($this->command) {
                $this->command->line("Processing {$meta['label']} ({$meta['file']})...");
            }

            $importer = BaseMasterImport::for($key);
            $res = $importer->commit($filePath);

            $results[] = [
                'Entity' => $meta['label'],
                'File' => $meta['file'],
                'Created' => $res['created'] ?? 0,
                'Updated' => $res['updated'] ?? 0,
                'Skipped' => $res['skipped'] ?? 0,
                'Errors' => count($res['errors'] ?? []),
            ];
        }

        if ($this->command) {
            $this->command->newLine();
            $this->command->info('=== Legacy Master Data Import Summary ===');
            $this->command->table(['Entity', 'File', 'Created', 'Updated', 'Skipped', 'Errors'], $results);

            // Display statistics
            $totalProducts = Product::count();
            $dutyFreeCount = Product::where('is_duty_free_eligible', true)->count();
            $conversionsCount = UomConversion::count();

            $this->command->newLine();
            $this->command->info('=== Key Statistics ===');
            $this->command->line("• Total Products in Database: {$totalProducts}");
            $this->command->line("• Duty-Free Eligible Products: {$dutyFreeCount}");
            $this->command->line("• Auto-Created UOM Conversions: {$conversionsCount}");
        }
    }
}
