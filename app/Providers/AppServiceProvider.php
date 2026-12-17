<?php

namespace App\Providers;

use App\Models\AccountMapping;
use App\Models\BankAccount;
use App\Models\BankReconciliation;
use App\Models\Branch;
use App\Models\CashierShift;
use App\Models\ChartOfAccount;
use App\Models\Cheque;
use App\Models\ChequeTemplate;
use App\Models\Counter;
use App\Models\Currency;
use App\Models\CustomerCreditNote;
use App\Models\CustomerPayment;
use App\Models\DeliveryNote;
use App\Models\ExchangeRate;
use App\Models\FacilityType;
use App\Models\FiscalPeriod;
use App\Models\JournalEntry;
use App\Models\OmanPermit;
use App\Models\PaymentTerm;
use App\Models\RetailSale;
use App\Models\SalesInvoice;
use App\Models\SalesOrder;
use App\Models\StandardJournalTemplate;
use App\Models\StockBatch;
use App\Models\SupplierBill;
use App\Models\SupplierDebitNote;
use App\Models\SupplierPayment;
use App\Models\TaxVatRate;
use App\Models\Uom;
use App\Models\WholesaleQuotation;
use App\Policies\AccountMappingPolicy;
use App\Policies\BankAccountPolicy;
use App\Policies\BankReconciliationPolicy;
use App\Policies\BranchPolicy;
use App\Policies\CashierShiftPolicy;
use App\Policies\ChartOfAccountPolicy;
use App\Policies\ChequePolicy;
use App\Policies\ChequeTemplatePolicy;
use App\Policies\CounterPolicy;
use App\Policies\CurrencyPolicy;
use App\Policies\CustomerCreditNotePolicy;
use App\Policies\CustomerPaymentPolicy;
use App\Policies\DeliveryNotePolicy;
use App\Policies\ExchangeRatePolicy;
use App\Policies\FacilityTypePolicy;
use App\Policies\FiscalPeriodPolicy;
use App\Policies\JournalEntryPolicy;
use App\Policies\OmanPermitPolicy;
use App\Policies\PaymentTermPolicy;
use App\Policies\RetailSalePolicy;
use App\Policies\SalesInvoicePolicy;
use App\Policies\SalesOrderPolicy;
use App\Policies\StandardJournalTemplatePolicy;
use App\Policies\StockBatchPolicy;
use App\Policies\SupplierBillPolicy;
use App\Policies\SupplierDebitNotePolicy;
use App\Policies\SupplierPaymentPolicy;
use App\Policies\TaxVatRatePolicy;
use App\Policies\UomPolicy;
use App\Policies\WholesaleQuotationPolicy;
use App\Services\AccountMappingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(AccountMappingService::class);

        $this->app->bind(\App\Services\Permit\PermitScreenshotExtractor::class, function ($app) {
            $driver = config('rmsc.permit_extraction.driver', 'tesseract');
            return match ($driver) {
                'tesseract' => new \App\Services\Permit\TesseractExtractor(
                    parser: $app->make(\App\Services\Permit\PermitTextParser::class)
                ),
                'gemini' => new \App\Services\Permit\Drivers\GeminiPermitExtractor(),
                'anthropic' => new \App\Services\Permit\Drivers\AnthropicPermitExtractor(),
                'fake' => new \App\Services\Permit\Drivers\FakePermitExtractor(),
                default => new \App\Services\Permit\Drivers\NullPermitExtractor(),
            };
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Prevent destructive commands (migrate:fresh, db:wipe, etc.) in production or when PROTECT_DB is set
        DB::prohibitDestructiveCommands($this->app->isProduction() || env('PROTECT_DB', false));

        Gate::policy(CashierShift::class, CashierShiftPolicy::class);
        Gate::policy(Branch::class, BranchPolicy::class);
        Gate::policy(Counter::class, CounterPolicy::class);
        Gate::policy(RetailSale::class, RetailSalePolicy::class);
        Gate::policy(OmanPermit::class, OmanPermitPolicy::class);
        Gate::policy(\App\Models\PermitVerification::class, \App\Policies\PermitVerificationPolicy::class);

        // Sprint 3.3 Wholesale & Credit Policies
        Gate::policy(\App\Models\Customer::class, \App\Policies\CustomerPolicy::class);
        Gate::policy(WholesaleQuotation::class, WholesaleQuotationPolicy::class);
        Gate::policy(SalesOrder::class, SalesOrderPolicy::class);
        Gate::policy(DeliveryNote::class, DeliveryNotePolicy::class);
        Gate::policy(SalesInvoice::class, SalesInvoicePolicy::class);
        Gate::policy(CustomerPayment::class, CustomerPaymentPolicy::class);

        // Master Data Policies
        Gate::policy(PaymentTerm::class, PaymentTermPolicy::class);
        Gate::policy(FacilityType::class, FacilityTypePolicy::class);
        Gate::policy(Uom::class, UomPolicy::class);
        Gate::policy(TaxVatRate::class, TaxVatRatePolicy::class);

        // Promotions Policy
        Gate::policy(\App\Models\Promotion::class, \App\Policies\PromotionPolicy::class);

        // Warehouse & Inventory Policies
        Gate::policy(StockBatch::class, StockBatchPolicy::class);

        // Phase 5 Finance Policies
        Gate::policy(BankAccount::class, BankAccountPolicy::class);
        Gate::policy(BankReconciliation::class, BankReconciliationPolicy::class);
        Gate::policy(ChartOfAccount::class, ChartOfAccountPolicy::class);
        Gate::policy(Cheque::class, ChequePolicy::class);
        Gate::policy(ChequeTemplate::class, ChequeTemplatePolicy::class);
        Gate::policy(FiscalPeriod::class, FiscalPeriodPolicy::class);
        Gate::policy(JournalEntry::class, JournalEntryPolicy::class);
        Gate::policy(ExchangeRate::class, ExchangeRatePolicy::class);
        Gate::policy(Currency::class, CurrencyPolicy::class);
        Gate::policy(AccountMapping::class, AccountMappingPolicy::class);
        Gate::policy(CustomerCreditNote::class, CustomerCreditNotePolicy::class);
        Gate::policy(StandardJournalTemplate::class, StandardJournalTemplatePolicy::class);
        Gate::policy(SupplierBill::class, SupplierBillPolicy::class);
        Gate::policy(SupplierDebitNote::class, SupplierDebitNotePolicy::class);
        Gate::policy(SupplierPayment::class, SupplierPaymentPolicy::class);
    }
}
