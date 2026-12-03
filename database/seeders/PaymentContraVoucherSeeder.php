<?php

namespace Database\Seeders;

use App\Models\AccountGroup;
use App\Models\AccountType;
use App\Models\BankAccount;
use App\Models\Branch;
use App\Models\ChartOfAccount;
use App\Models\FiscalPeriod;
use App\Models\JournalEntry;
use App\Models\User;
use App\Services\CurrencyService;
use App\Services\JournalService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PaymentContraVoucherSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            if (isset($this->command)) {
                $this->command->warn('Refusing to run PaymentContraVoucherSeeder in production.');
            }

            return;
        }

        if (ChartOfAccount::count() === 0) {
            $this->call(ChartOfAccountsSeeder::class);
        }

        if (BankAccount::count() === 0) {
            $this->call(BankAccountSeeder::class);
        }

        $openPeriod = FiscalPeriod::query()
            ->where('status', 'OPEN')
            ->whereDate('start_date', '<=', now()->toDateString())
            ->whereDate('end_date', '>=', now()->toDateString())
            ->first()
            ?? FiscalPeriod::query()->where('status', 'OPEN')->orderByDesc('start_date')->first();

        if (! $openPeriod) {
            if (isset($this->command)) {
                $this->command->warn('No OPEN fiscal period found. Open a fiscal period first before seeding vouchers.');
            }

            return;
        }

        $voucherDate = now()->between($openPeriod->start_date, $openPeriod->end_date)
            ? now()->toDateString()
            : $openPeriod->end_date->toDateString();

        $userId = User::where('username', 'admin')->value('user_id') ?? User::value('user_id');
        $branchMct = Branch::where('branch_code', 'BR-MCT')->first() ?? Branch::first();
        $branchSll = Branch::where('branch_code', 'BR-SLL')->first() ?? $branchMct;

        $assetType = AccountType::where('type_code', 'ASSET')->firstOrFail();
        $expenseType = AccountType::where('type_code', 'EXPENSE')->firstOrFail();
        $currentAssetsHeader = ChartOfAccount::where('account_code', '1100')->first();
        $opexHeader = ChartOfAccount::where('account_code', '5200')->first();

        $currentAssetsGroup = AccountGroup::where('account_type_id', $assetType->account_type_id)
            ->where('group_name', 'Current Assets')
            ->first();
        $opexGroup = AccountGroup::where('account_type_id', $expenseType->account_type_id)
            ->where('group_name', 'Operating Expenses')
            ->first();

        $ensureGl = function (string $code, string $name, AccountType $type, ?AccountGroup $group, ?ChartOfAccount $parent): ChartOfAccount {
            return ChartOfAccount::firstOrCreate(
                ['account_code' => $code],
                [
                    'account_name' => $name,
                    'account_type_id' => $type->account_type_id,
                    'account_group_id' => $group?->account_group_id,
                    'parent_account_id' => $parent?->account_id,
                    'is_group' => false,
                    'is_active' => true,
                    'is_system' => false,
                ]
            );
        };

        $cashMain = $ensureGl('1110', 'Cash on Hand', $assetType, $currentAssetsGroup, $currentAssetsHeader);
        $pettyCash = $ensureGl('1160', 'Petty Cash — Branches', $assetType, $currentAssetsGroup, $currentAssetsHeader);
        $bankMain = $ensureGl('1120', 'Bank Accounts', $assetType, $currentAssetsGroup, $currentAssetsHeader);
        $bankCorp = $ensureGl('1170', 'Bank Muscat Corporate Account', $assetType, $currentAssetsGroup, $currentAssetsHeader);
        $opexUtil = $ensureGl('5210', 'Warehouse Rent & Utilities', $expenseType, $opexGroup, $opexHeader);
        $opexFreight = $ensureGl('5230', 'Freight, Bayan & Customs Charges', $expenseType, $opexGroup, $opexHeader);

        $baseCode = app(CurrencyService::class)->getBaseCurrencyCode();
        /** @var JournalService $journalService */
        $journalService = app(JournalService::class);

        $vouchers = [
            [
                'header' => [
                    'journal_date' => $voucherDate,
                    'branch_id' => $branchMct?->branch_id,
                    'source_type' => 'CASH_PAYMENT',
                    'reference_no' => 'SEED-CPV-001',
                    'payee_name' => 'Muscat Courier & Express LLC',
                    'narration' => 'Seed: Urgent customs document courier charges',
                ],
                'lines' => [
                    ['account_id' => $opexFreight->account_id, 'currency_code' => $baseCode, 'debit' => 42.500, 'credit' => 0.0, 'narration' => 'Airway & customs dispatch courier'],
                    ['account_id' => $cashMain->account_id, 'currency_code' => $baseCode, 'debit' => 0.0, 'credit' => 42.500, 'narration' => 'Cash paid at Muscat counter'],
                ],
            ],
            [
                'header' => [
                    'journal_date' => $voucherDate,
                    'branch_id' => $branchMct?->branch_id,
                    'source_type' => 'BANK_PAYMENT',
                    'reference_no' => 'SEED-BPV-001',
                    'payee_name' => 'Al Maha Logistics & Cold Storage',
                    'cheque_no' => 'CHQ-784512',
                    'cheque_date' => $voucherDate,
                    'narration' => 'Seed: Monthly warehouse storage & logistics settlement',
                ],
                'lines' => [
                    ['account_id' => $opexUtil->account_id, 'currency_code' => $baseCode, 'debit' => 850.000, 'credit' => 0.0, 'narration' => 'Warehouse cold storage lease'],
                    ['account_id' => $opexFreight->account_id, 'currency_code' => $baseCode, 'debit' => 175.000, 'credit' => 0.0, 'narration' => 'Port handling & gate pass fees'],
                    ['account_id' => $bankMain->account_id, 'currency_code' => $baseCode, 'debit' => 0.0, 'credit' => 1025.000, 'narration' => 'Bank Muscat cheque CHQ-784512'],
                ],
            ],
            [
                'header' => [
                    'journal_date' => $voucherDate,
                    'branch_id' => $branchMct?->branch_id,
                    'source_type' => 'BANK_PAYMENT',
                    'reference_no' => 'SEED-BPV-002',
                    'payee_name' => 'Oman Electricity & Utility Services',
                    'cheque_no' => 'CHQ-784519',
                    'cheque_date' => $voucherDate,
                    'narration' => 'Seed: Depot electricity & water utility settlement',
                ],
                'lines' => [
                    ['account_id' => $opexUtil->account_id, 'currency_code' => $baseCode, 'debit' => 215.750, 'credit' => 0.0, 'narration' => 'Monthly electricity & water bill'],
                    ['account_id' => $bankCorp->account_id, 'currency_code' => $baseCode, 'debit' => 0.0, 'credit' => 215.750, 'narration' => 'Bank Muscat Corporate transfer'],
                ],
            ],
            [
                'header' => [
                    'journal_date' => $voucherDate,
                    'branch_id' => $branchMct?->branch_id,
                    'source_type' => 'CONTRA',
                    'reference_no' => 'SEED-CTR-001',
                    'narration' => 'Seed: Daily counter cash deposit into Bank Muscat Ruwi',
                ],
                'lines' => [
                    ['account_id' => $bankMain->account_id, 'currency_code' => $baseCode, 'debit' => 1500.000, 'credit' => 0.0, 'narration' => 'Cash deposited to Bank Muscat Ruwi'],
                    ['account_id' => $cashMain->account_id, 'currency_code' => $baseCode, 'debit' => 0.0, 'credit' => 1500.000, 'narration' => 'Cash withdrawn from main counter safe'],
                ],
            ],
            [
                'header' => [
                    'journal_date' => $voucherDate,
                    'branch_id' => $branchSll?->branch_id,
                    'source_type' => 'CONTRA',
                    'reference_no' => 'SEED-CTR-002',
                    'narration' => 'Seed: Petty cash float transfer to Salalah branch',
                ],
                'lines' => [
                    ['account_id' => $pettyCash->account_id, 'currency_code' => $baseCode, 'debit' => 300.000, 'credit' => 0.0, 'narration' => 'Branch petty cash float top-up'],
                    ['account_id' => $bankCorp->account_id, 'currency_code' => $baseCode, 'debit' => 0.0, 'credit' => 300.000, 'narration' => 'Bank transfer to Salalah custodian'],
                ],
            ],
            [
                'header' => [
                    'journal_date' => $voucherDate,
                    'branch_id' => $branchSll?->branch_id,
                    'source_type' => 'PETTY_CASH',
                    'reference_no' => 'SEED-PCV-001',
                    'payee_name' => 'Salim Al-Harthy (Driver)',
                    'narration' => 'Seed: Delivery van fuel & highway toll',
                ],
                'lines' => [
                    ['account_id' => $opexUtil->account_id, 'currency_code' => $baseCode, 'debit' => 18.250, 'credit' => 0.0, 'narration' => 'Fuel & highway toll receipt'],
                    ['account_id' => $pettyCash->account_id, 'currency_code' => $baseCode, 'debit' => 0.0, 'credit' => 18.250, 'narration' => 'Paid from Salalah petty cash'],
                ],
            ],
        ];

        DB::transaction(function () use ($vouchers, $journalService, $userId) {
            foreach ($vouchers as $v) {
                if (JournalEntry::where('reference_no', $v['header']['reference_no'])->exists()) {
                    continue;
                }

                $draft = $journalService->createDraft($v['header'], $v['lines'], $userId);
                $journalService->post($draft, $userId);
            }
        });
    }
}
