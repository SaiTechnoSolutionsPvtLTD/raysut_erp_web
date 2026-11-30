<?php

namespace App\Console\Commands;

use App\Models\Product;
use App\Models\Uom;
use App\Models\UomConversion;
use Illuminate\Console\Command;

class SeedCartonConversionsCommand extends Command
{
    protected $signature = 'uom:seed-carton-conversions {--dry-run : Simulate the scan without writing to the database}';
    protected $description = 'Scan products and seed product-level carton (CTN) to base conversions based on pack size';

    public function handle(): int
    {
        $isDryRun = (bool) $this->option('dry-run');
        if ($isDryRun) {
            $this->info('Running in DRY-RUN mode. No changes will be saved.');
        }

        $ctn = Uom::where('uom_code', 'CTN')->first();
        if (! $ctn) {
            $this->error("UOM 'CTN' not found. Please ensure CTN exists in the UOM table.");
            return 1;
        }

        $allowedBaseCodes = ['CAN', 'BTL', 'NOS', 'PCS'];
        $products = Product::with('baseUom')->get();

        $scanned = 0;
        $created = 0;
        $existing = 0;
        $skipped = 0;
        $samples = [];

        foreach ($products as $prod) {
            $scanned++;
            $baseCode = strtoupper(trim((string) ($prod->baseUom?->uom_code ?? '')));

            if (! in_array($baseCode, $allowedBaseCodes, true)) {
                $skipped++;
                continue;
            }

            // Pattern matching on pack_size first, then product_name
            $factor = $this->extractCartonFactor((string) $prod->pack_size)
                ?: $this->extractCartonFactor((string) $prod->product_name);

            if (! $factor || $factor <= 0) {
                $skipped++;
                continue;
            }

            if (count($samples) < 30) {
                $samples[] = [
                    'sku' => $prod->sku_code,
                    'name' => mb_strimwidth($prod->product_name, 0, 36, '...'),
                    'pack_size' => $prod->pack_size ?: 'N/A',
                    'base_uom' => $baseCode,
                    'parsed_factor' => "1 CTN = {$factor} {$baseCode}",
                ];
            }

            // Check if conversion already exists
            $conv = UomConversion::where('product_id', $prod->product_id)
                ->where('from_uom_id', $ctn->uom_id)
                ->where('to_uom_id', $prod->base_uom_id)
                ->first();

            if ($conv) {
                if ((int) round((float) $conv->conversion_factor) === $factor) {
                    $existing++;
                    continue;
                }
                if (! $isDryRun) {
                    $conv->update([
                        'conversion_factor' => $factor,
                        'is_active' => true,
                    ]);
                }
                $created++;
            } else {
                if (! $isDryRun) {
                    UomConversion::create([
                        'product_id' => $prod->product_id,
                        'from_uom_id' => $ctn->uom_id,
                        'to_uom_id' => $prod->base_uom_id,
                        'conversion_factor' => $factor,
                        'is_active' => true,
                    ]);
                }
                $created++;
            }
        }

        $this->table(
            ['Metric', 'Count'],
            [
                ['Products Scanned', $scanned],
                ['To Create / Update', $created],
                ['Already Existing', $existing],
                ['Skipped / Unparsed', $skipped],
            ]
        );

        if (! empty($samples)) {
            $this->newLine();
            $this->info('--- Sample of Parsed Products (Up to 30) ---');
            $this->table(['SKU', 'Product Name', 'Pack Size', 'Base UOM', 'Parsed Factor'], $samples);
        }

        $this->info("Completed. Products scanned: {$scanned}, created/updated: {$created}, already existing: {$existing}, skipped: {$skipped}.");
        return 0;
    }

    protected function extractCartonFactor(string $text): ?int
    {
        $text = trim($text);
        if ($text === '') {
            return null;
        }

        // Matches: "24X33 CL", "24 x 44", "12 X 1 LTR", "24X50", "12x75", "24x12x6x1"
        if (preg_match('/\b(\d{1,4})\s*[xX]\s*[\d.]+/i', $text, $matches)) {
            $val = (int) $matches[1];
            return $val > 0 ? $val : null;
        }

        return null;
    }
}
