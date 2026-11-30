<?php

namespace App\Console\Commands;

use App\Models\ProductCategory;
use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Services\PosCheckoutService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

class PosOptimizeCommand extends Command
{
    protected $signature = 'pos:optimize';
    protected $description = 'Cache Laravel configurations, routes, views, and pre-warm POS static lookups';

    public function handle(): int
    {
        $this->info('Optimizing POS system & caching configuration, routes, and views...');

        if (! app()->environment('testing')) {
            try {
                Artisan::call('config:cache');
                $this->line('  ✓ Configuration cached.');
            } catch (\Throwable $e) {
                $this->warn('  ! config:cache skipped: ' . $e->getMessage());
            }

            try {
                Artisan::call('route:cache');
                $this->line('  ✓ Routes cached.');
            } catch (\Throwable $e) {
                $this->warn('  ! route:cache skipped: ' . $e->getMessage());
            }

            try {
                Artisan::call('view:cache');
                $this->line('  ✓ Views cached.');
            } catch (\Throwable $e) {
                $this->warn('  ! view:cache skipped: ' . $e->getMessage());
            }
        }

        // Pre-warm static lookups
        $this->info('Pre-warming POS static caches...');
        Cache::remember('pos_categories_list', 600, function () {
            return ProductCategory::select(['category_id', 'category_name'])
                ->orderBy('category_name')
                ->get()
                ->pluck('category_name')
                ->toArray();
        });
        Cache::remember('pos_categories_map', 600, function () {
            return ProductCategory::all()->keyBy('category_id');
        });
        $this->line('  ✓ Categories cached.');

        Cache::remember('pos_tax_rates', 600, function () {
            return TaxVatRate::where('is_active', true)->get();
        });
        Cache::remember('pos_tax_rates_map', 600, function () {
            return TaxVatRate::all()->keyBy('tax_rate_id');
        });
        $this->line('  ✓ Tax rates cached.');

        Cache::remember('pos_uoms', 600, function () {
            return Uom::all();
        });
        Cache::remember('pos_uoms_map', 600, function () {
            return Uom::all()->keyBy('uom_id');
        });
        $this->line('  ✓ UOM list cached.');

        Cache::remember('global_uom_conversions_cache', 600, function () {
            return \App\Models\UomConversion::whereNull('product_id')
                ->where('is_active', true)
                ->with(['fromUom', 'toUom'])
                ->get();
        });
        $this->line('  ✓ Global UOM conversions cached.');

        try {
            app(PosCheckoutService::class)->resolveSaleWarehouse();
            $this->line('  ✓ Default POS sale warehouse resolved & cached.');
        } catch (\Throwable $e) {
            // Ignore if no warehouse seeded yet
        }

        $this->info('POS Optimization complete. Ready for high-throughput billing.');

        return Command::SUCCESS;
    }
}
