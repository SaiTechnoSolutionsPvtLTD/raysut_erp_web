<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\CustomerCreditNote;
use App\Models\SalesInvoice;
use App\Models\SupplierBill;
use App\Models\SupplierDebitNote;
use App\Models\TaxVatRate;
use App\Models\User;
use Carbon\Carbon;
use DomainException;
use Illuminate\Support\Facades\DB;

class CreditDebitNoteService
{
    public function __construct(
        protected JournalService $journalService,
        protected AccountMappingService $mappingService,
        protected TaxPostingService $taxPostingService,
        protected DocumentSequenceService $sequenceService,
        protected CurrencyService $currencyService
    ) {}

    public function createCreditNote(array $data, User $user): CustomerCreditNote
    {
        return DB::transaction(function () use ($data, $user) {
            $customerId = (int) $data['customer_id'];
            $invoice = SalesInvoice::with('salesOrder')->lockForUpdate()->findOrFail((int) $data['invoice_id']);

            if ((int) $invoice->customer_id !== $customerId) {
                throw new DomainException('Selected invoice does not belong to the selected customer.');
            }

            if ($invoice->status === 'VOIDED' || ! in_array($invoice->status, ['POSTED', 'PARTIALLY_PAID'], true)) {
                throw new DomainException("Credit notes can only be issued against posted/open invoices (current: {$invoice->status}).");
            }

            $noteDate = Carbon::parse($data['note_date'])->toDateString();
            $taxable = round((float) $data['taxable_amount'], 3);
            if ($taxable <= 0) {
                throw new DomainException('Taxable amount must be greater than zero.');
            }

            $rate = ! empty($data['tax_rate_id']) ? TaxVatRate::findOrFail((int) $data['tax_rate_id']) : null;
            $ratePercent = $rate ? (float) $rate->rate_percent : 0.0;
            $vatAmount = $ratePercent > 0 ? round($taxable * ($ratePercent / 100), 3) : 0.0;
            $totalAmount = round($taxable + $vatAmount, 3);

            $openBalance = round(max(
                0.0,
                (float) $invoice->grand_total - (float) $invoice->amount_paid - (float) ($invoice->credited_amount ?? 0)
            ), 3);

            if ($totalAmount > ($openBalance + 0.0005)) {
                $totFmt = number_format($totalAmount, 3);
                $openFmt = number_format($openBalance, 3);
                throw new DomainException("Credit note total ({$totFmt} OMR) exceeds invoice open balance ({$openFmt} OMR).");
            }

            $branchId = (int) ($invoice->branch_id ?: $user->default_branch_id ?: Branch::value('branch_id') ?: 1);
            $noteNo = $this->sequenceService->generateVoucherNumber('CN', $branchId);
            $reason = trim((string) $data['reason']);

            $note = CustomerCreditNote::create([
                'note_no' => $noteNo,
                'note_date' => $noteDate,
                'customer_id' => $customerId,
                'invoice_id' => $invoice->invoice_id,
                'reason' => $reason,
                'taxable_amount' => $taxable,
                'tax_rate_id' => $rate?->tax_rate_id,
                'vat_amount' => $vatAmount,
                'total_amount' => $totalAmount,
                'status' => 'POSTED',
                'created_by' => $user->user_id,
            ]);

            $rawChannel = strtoupper((string) ($invoice->order_channel ?: $invoice->salesOrder?->order_channel ?: 'WHOLESALE'));
            $module = $this->mappingService->normalizeModule($rawChannel);
            $salesAccount = $this->mappingService->account($module, 'SALES');
            $receivableModule = $module === 'RETAIL' ? 'WHOLESALE' : $module;
            $receivableAccount = $this->mappingService->account($receivableModule, 'RECEIVABLE');
            $baseCode = $this->currencyService->getBaseCurrencyCode();

            $lines = [
                [
                    'account_id' => $salesAccount->account_id,
                    'currency_code' => $baseCode,
                    'debit' => $taxable,
                    'credit' => 0.0,
                    'narration' => "Sales credit note {$noteNo} for {$invoice->invoice_no}",
                ],
            ];

            if ($rate && $ratePercent > 0 && $vatAmount >= 0.0005) {
                $lines[] = $this->taxPostingService->vatLine($rate, 'OUTPUT', $taxable, $vatAmount, 'DEBIT');
            }

            $lines[] = [
                'account_id' => $receivableAccount->account_id,
                'currency_code' => $baseCode,
                'debit' => 0.0,
                'credit' => $totalAmount,
                'narration' => "Receivable adjustment {$noteNo} ({$invoice->invoice_no})",
            ];

            $draft = $this->journalService->createDraft([
                'journal_date' => $noteDate,
                'branch_id' => $branchId,
                'source_type' => 'CREDIT_NOTE',
                'source_id' => (int) $note->note_id,
                'reference_no' => $noteNo,
                'narration' => "Customer Credit Note {$noteNo} — {$invoice->invoice_no}: {$reason}",
            ], $lines, $user->user_id);

            $posted = $this->journalService->post($draft, $user->user_id);
            $note->update(['journal_id' => $posted->journal_id]);

            $newCredited = round((float) ($invoice->credited_amount ?? 0) + $totalAmount, 3);
            $settled = round((float) $invoice->amount_paid + $newCredited, 3);
            $invoice->credited_amount = $newCredited;
            $invoice->status = $settled >= ((float) $invoice->grand_total - 0.001) ? 'PAID' : 'PARTIALLY_PAID';
            $invoice->save();

            AuditLog::create([
                'user_id' => $user->user_id,
                'module_name' => 'Finance — Core Accounting',
                'action' => 'CREATE_CUSTOMER_CREDIT_NOTE',
                'record_table' => 'customer_credit_notes',
                'record_id' => $note->note_id,
                'details_json' => [
                    'note_no' => $noteNo,
                    'invoice_id' => $invoice->invoice_id,
                    'invoice_no' => $invoice->invoice_no,
                    'total_amount' => $totalAmount,
                    'journal_id' => $posted->journal_id,
                ],
                'ip_address' => request()?->ip() ?? '127.0.0.1',
            ]);

            return $note->fresh(['customer', 'invoice', 'taxRate', 'journal']);
        });
    }

    public function cancelCreditNote(CustomerCreditNote $note, string $reason, User $user, ?string $cancelDate = null): CustomerCreditNote
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 3) {
            throw new DomainException('A cancellation reason of at least 3 characters is required.');
        }

        return DB::transaction(function () use ($note, $reason, $user, $cancelDate) {
            $freshNote = CustomerCreditNote::with('journal')->lockForUpdate()->findOrFail($note->note_id);
            if ($freshNote->status !== 'POSTED') {
                throw new DomainException("Credit note {$freshNote->note_no} is already {$freshNote->status}.");
            }

            $invoice = SalesInvoice::lockForUpdate()->findOrFail($freshNote->invoice_id);
            if ($freshNote->journal) {
                $this->journalService->reverse(
                    $freshNote->journal->fresh(),
                    $user->user_id,
                    $cancelDate ?: now()->toDateString(),
                    "Cancel Credit Note {$freshNote->note_no}: {$reason}"
                );
            }

            $newCredited = max(0.0, round((float) ($invoice->credited_amount ?? 0) - (float) $freshNote->total_amount, 3));
            if ($newCredited < 0.0005) {
                $newCredited = 0.0;
            }
            $invoice->credited_amount = $newCredited;

            if ($invoice->status !== 'VOIDED') {
                $settled = round((float) $invoice->amount_paid + $newCredited, 3);
                if ($settled < 0.0005) {
                    $invoice->status = 'POSTED';
                } elseif ($settled >= ((float) $invoice->grand_total - 0.001)) {
                    $invoice->status = 'PAID';
                } else {
                    $invoice->status = 'PARTIALLY_PAID';
                }
            }
            $invoice->save();

            $freshNote->update([
                'status' => 'CANCELLED',
                'cancel_reason' => $reason,
            ]);

            AuditLog::create([
                'user_id' => $user->user_id,
                'module_name' => 'Finance — Core Accounting',
                'action' => 'CANCEL_CUSTOMER_CREDIT_NOTE',
                'record_table' => 'customer_credit_notes',
                'record_id' => $freshNote->note_id,
                'details_json' => [
                    'note_no' => $freshNote->note_no,
                    'invoice_id' => $invoice->invoice_id,
                    'reason' => $reason,
                ],
                'ip_address' => request()?->ip() ?? '127.0.0.1',
            ]);

            return $freshNote->fresh(['customer', 'invoice', 'taxRate', 'journal']);
        });
    }

    public function createDebitNote(array $data, User $user): SupplierDebitNote
    {
        return DB::transaction(function () use ($data, $user) {
            $supplierId = (int) $data['supplier_id'];
            $bill = SupplierBill::lockForUpdate()->findOrFail((int) $data['bill_id']);

            if ((int) $bill->supplier_id !== $supplierId) {
                throw new DomainException('Selected supplier bill does not belong to the selected supplier.');
            }

            if ($bill->status === 'VOID' || ! in_array($bill->status, ['OPEN', 'PARTIALLY_PAID'], true)) {
                throw new DomainException("Debit notes can only be issued against open/partially paid supplier bills (current: {$bill->status}).");
            }

            $noteDate = Carbon::parse($data['note_date'])->toDateString();
            $taxable = round((float) $data['taxable_amount'], 3);
            if ($taxable <= 0) {
                throw new DomainException('Taxable amount must be greater than zero.');
            }

            $rate = ! empty($data['tax_rate_id']) ? TaxVatRate::findOrFail((int) $data['tax_rate_id']) : null;
            $ratePercent = $rate ? (float) $rate->rate_percent : 0.0;
            $vatAmount = $ratePercent > 0 ? round($taxable * ($ratePercent / 100), 3) : 0.0;
            $totalAmount = round($taxable + $vatAmount, 3);

            $openBalance = round(max(
                0.0,
                (float) $bill->base_amount - (float) $bill->paid_amount - (float) ($bill->debited_amount ?? 0)
            ), 3);

            if ($totalAmount > ($openBalance + 0.0005)) {
                $totFmt = number_format($totalAmount, 3);
                $openFmt = number_format($openBalance, 3);
                throw new DomainException("Debit note total ({$totFmt} OMR) exceeds supplier bill open balance ({$openFmt} OMR).");
            }

            $branchId = (int) ($bill->branch_id ?: $user->default_branch_id ?: Branch::value('branch_id') ?: 1);
            $noteNo = $this->sequenceService->generateVoucherNumber('DN', $branchId);
            $reason = trim((string) $data['reason']);

            $note = SupplierDebitNote::create([
                'note_no' => $noteNo,
                'note_date' => $noteDate,
                'supplier_id' => $supplierId,
                'bill_id' => $bill->bill_id,
                'reason' => $reason,
                'taxable_amount' => $taxable,
                'tax_rate_id' => $rate?->tax_rate_id,
                'vat_amount' => $vatAmount,
                'total_amount' => $totalAmount,
                'status' => 'POSTED',
                'created_by' => $user->user_id,
            ]);

            $payableAccount = $this->mappingService->account('PURCHASE', 'PAYABLE');
            $inventoryAccount = $this->mappingService->account('PURCHASE', 'INVENTORY');
            $baseCode = $this->currencyService->getBaseCurrencyCode();

            $lines = [
                [
                    'account_id' => $payableAccount->account_id,
                    'currency_code' => $baseCode,
                    'debit' => $totalAmount,
                    'credit' => 0.0,
                    'narration' => "Payable adjustment {$noteNo} ({$bill->bill_no})",
                ],
                [
                    'account_id' => $inventoryAccount->account_id,
                    'currency_code' => $baseCode,
                    'debit' => 0.0,
                    'credit' => $taxable,
                    'narration' => "Purchase debit note {$noteNo} for {$bill->bill_no}",
                ],
            ];

            if ($rate && $ratePercent > 0 && $vatAmount >= 0.0005) {
                $lines[] = $this->taxPostingService->vatLine($rate, 'INPUT', $taxable, $vatAmount, 'CREDIT');
            }

            $draft = $this->journalService->createDraft([
                'journal_date' => $noteDate,
                'branch_id' => $branchId,
                'source_type' => 'DEBIT_NOTE',
                'source_id' => (int) $note->note_id,
                'reference_no' => $noteNo,
                'narration' => "Supplier Debit Note {$noteNo} — {$bill->bill_no}: {$reason}",
            ], $lines, $user->user_id);

            $posted = $this->journalService->post($draft, $user->user_id);
            $note->update(['journal_id' => $posted->journal_id]);

            $newDebited = round((float) ($bill->debited_amount ?? 0) + $totalAmount, 3);
            $remaining = round((float) $bill->base_amount - (float) $bill->paid_amount - $newDebited, 3);
            $bill->update([
                'debited_amount' => $newDebited,
                'status' => $remaining < 0.0005 ? 'PAID' : 'PARTIALLY_PAID',
            ]);

            AuditLog::create([
                'user_id' => $user->user_id,
                'module_name' => 'Finance — Core Accounting',
                'action' => 'CREATE_SUPPLIER_DEBIT_NOTE',
                'record_table' => 'supplier_debit_notes',
                'record_id' => $note->note_id,
                'details_json' => [
                    'note_no' => $noteNo,
                    'bill_id' => $bill->bill_id,
                    'bill_no' => $bill->bill_no,
                    'total_amount' => $totalAmount,
                    'journal_id' => $posted->journal_id,
                ],
                'ip_address' => request()?->ip() ?? '127.0.0.1',
            ]);

            return $note->fresh(['supplier', 'bill', 'taxRate', 'journal']);
        });
    }

    public function cancelDebitNote(SupplierDebitNote $note, string $reason, User $user, ?string $cancelDate = null): SupplierDebitNote
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 3) {
            throw new DomainException('A cancellation reason of at least 3 characters is required.');
        }

        return DB::transaction(function () use ($note, $reason, $user, $cancelDate) {
            $freshNote = SupplierDebitNote::with('journal')->lockForUpdate()->findOrFail($note->note_id);
            if ($freshNote->status !== 'POSTED') {
                throw new DomainException("Debit note {$freshNote->note_no} is already {$freshNote->status}.");
            }

            $bill = SupplierBill::lockForUpdate()->findOrFail($freshNote->bill_id);
            if ($freshNote->journal) {
                $this->journalService->reverse(
                    $freshNote->journal->fresh(),
                    $user->user_id,
                    $cancelDate ?: now()->toDateString(),
                    "Cancel Debit Note {$freshNote->note_no}: {$reason}"
                );
            }

            $newDebited = max(0.0, round((float) ($bill->debited_amount ?? 0) - (float) $freshNote->total_amount, 3));
            if ($newDebited < 0.0005) {
                $newDebited = 0.0;
            }

            $newStatus = $bill->status;
            if ($bill->status !== 'VOID') {
                $settled = round((float) $bill->paid_amount + $newDebited, 3);
                if ($settled < 0.0005 && (float) $bill->paid_foreign_amount < 0.0005) {
                    $newStatus = 'OPEN';
                } elseif (round((float) $bill->base_amount - $settled, 3) < 0.0005) {
                    $newStatus = 'PAID';
                } else {
                    $newStatus = 'PARTIALLY_PAID';
                }
            }

            $bill->update([
                'debited_amount' => $newDebited,
                'status' => $newStatus,
            ]);

            $freshNote->update([
                'status' => 'CANCELLED',
                'cancel_reason' => $reason,
            ]);

            AuditLog::create([
                'user_id' => $user->user_id,
                'module_name' => 'Finance — Core Accounting',
                'action' => 'CANCEL_SUPPLIER_DEBIT_NOTE',
                'record_table' => 'supplier_debit_notes',
                'record_id' => $freshNote->note_id,
                'details_json' => [
                    'note_no' => $freshNote->note_no,
                    'bill_id' => $bill->bill_id,
                    'reason' => $reason,
                ],
                'ip_address' => request()?->ip() ?? '127.0.0.1',
            ]);

            return $freshNote->fresh(['supplier', 'bill', 'taxRate', 'journal']);
        });
    }
}
