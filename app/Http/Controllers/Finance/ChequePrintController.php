<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\BankAccount;
use App\Models\Cheque;
use App\Models\ChequeTemplate;
use App\Services\ArLedgerService;
use App\Services\CashBankDayBookService;
use App\Services\ChequePdfService;
use App\Services\ChequePrintService;
use App\Support\AmountInWords;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ChequePrintController extends Controller
{
    public function print(Request $request, Cheque $cheque, ChequePrintService $service)
    {
        $this->authorize('print', $cheque);

        $testMode = $request->boolean('test');
        $requestedMode = strtoupper(trim((string) $request->query('mode', '')));
        $mode = in_array($requestedMode, ChequeTemplate::PRINT_MODES, true) ? $requestedMode : null;

        $cheque->loadMissing('bankAccount.chequeTemplate');

        try {
            if (! $testMode) {
                $service->assertPrintable($cheque);
            }
            $data = $service->buildPrintData($cheque->bankAccount, $cheque, $testMode, null, $mode);
        } catch (DomainException $e) {
            abort(422, $e->getMessage());
        }

        $meta = ['is_reprint' => false, 'print_count' => (int) ($cheque->print_count ?? 0)];
        $handoffToken = null;
        if (! $testMode) {
            $meta = $service->recordPrint($cheque, (int) auth()->id(), (string) ($data['print_mode'] ?? 'LEAF'));
            $cheque->refresh();

            $handoffToken = bin2hex(random_bytes(16));
            $request->session()->put("cheque_pdf_handoff.{$handoffToken}", [
                'cheque_id' => $cheque->cheque_id,
                'user_id' => (int) auth()->id(),
            ]);
        }

        $templateImageUrl = $this->resolveImageUrl($cheque->bankAccount, null, $data);
        $pdfParams = ['cheque' => $cheque->cheque_id, 'mode' => $data['print_mode']];
        if ($testMode) {
            $pdfParams['test'] = 1;
        } elseif ($handoffToken) {
            $pdfParams['handoff'] = $handoffToken;
        }

        $response = response()->view('finance.cheque-print', [
            'cheque' => $cheque,
            'bankAccount' => $cheque->bankAccount,
            'template' => $cheque->bankAccount?->chequeTemplate,
            'templateImageUrl' => $templateImageUrl,
            'printPdfUrl' => route('finance.cheques.pdf', $pdfParams),
            'data' => $data,
            'isReprint' => $meta['is_reprint'],
            'printCount' => $meta['print_count'],
        ]);

        if ($meta['is_reprint']) {
            $response->header('X-Cheque-Print-Label', 'Reprint');
        }

        return $response;
    }

    public function printPdf(Request $request, Cheque $cheque, ChequePrintService $service, ChequePdfService $pdfService)
    {
        $this->authorize('print', $cheque);

        $testMode = $request->boolean('test');
        $requestedMode = strtoupper(trim((string) $request->query('mode', '')));
        $mode = in_array($requestedMode, ChequeTemplate::PRINT_MODES, true) ? $requestedMode : null;

        $cheque->loadMissing('bankAccount.chequeTemplate');

        try {
            if (! $testMode) {
                $service->assertPrintable($cheque);
            }
            $data = $service->buildPrintData($cheque->bankAccount, $cheque, $testMode, null, $mode);
        } catch (DomainException $e) {
            abort(422, $e->getMessage());
        }

        $meta = ['is_reprint' => (int) ($cheque->print_count ?? 0) > 1, 'print_count' => (int) ($cheque->print_count ?? 0)];
        if (! $testMode) {
            $handoffToken = trim((string) $request->query('handoff', ''));
            $alreadyRecorded = false;
            if ($handoffToken !== '') {
                $handoff = $request->session()->pull("cheque_pdf_handoff.{$handoffToken}");
                if (
                    is_array($handoff)
                    && (int) ($handoff['cheque_id'] ?? 0) === (int) $cheque->cheque_id
                    && (int) ($handoff['user_id'] ?? 0) === (int) auth()->id()
                ) {
                    $alreadyRecorded = true;
                }
            }

            if (! $alreadyRecorded) {
                $meta = $service->recordPrint($cheque, (int) auth()->id(), (string) ($data['print_mode'] ?? 'LEAF'));
                $cheque->refresh();
            }
        }

        $imageAbsolutePath = $this->resolveImageAbsolutePath($cheque->bankAccount, null, $data);
        $pdfBytes = $pdfService->renderPdf($data, $imageAbsolutePath);
        $safeNo = preg_replace('/[^A-Za-z0-9_-]/', '_', (string) $cheque->cheque_no);

        $response = response($pdfBytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "inline; filename=\"cheque-{$safeNo}.pdf\"",
            'X-Content-Type-Options' => 'nosniff',
        ]);

        if ($meta['is_reprint']) {
            $response->header('X-Cheque-Print-Label', 'Reprint');
        }

        return $response;
    }

    public function receivedSlip(
        Request $request,
        Cheque $cheque,
        CashBankDayBookService $dayBookService,
        ArLedgerService $arLedgerService
    ) {
        $this->authorize('view', $cheque);

        if ($cheque->direction !== 'RECEIVED' || in_array($cheque->status, ['CANCELLED', 'BOUNCED'], true)) {
            abort(422, "Cheque {$cheque->cheque_no} cannot open a Cheque Received Slip.");
        }

        $cheque->loadMissing(['bankAccount', 'voucher.branch', 'creator']);

        if ($cheque->voucher && $cheque->voucher->branch_id) {
            $accessible = $arLedgerService->resolveAccessibleBranchIds($request->user());
            if ($accessible !== null && ! in_array((int) $cheque->voucher->branch_id, $accessible, true)) {
                abort(403, 'You do not have access to this branch.');
            }
        }

        $amount = round((float) $cheque->amount, 3);

        return view('finance.cheque-received-slip', [
            'cheque' => $cheque,
            'company' => $dayBookService->resolveWholesaleCompanyHeader(),
            'amountInWords' => AmountInWords::inWords($amount, 'OMR'),
            'generatedBy' => $request->user()?->full_name ?: $request->user()?->username ?: 'System',
            'generatedAt' => now()->format('d/m/Y H:i'),
        ]);
    }

    public function alignmentTest(Request $request, BankAccount $bankAccount, ChequePrintService $service)
    {
        $this->authorize('view', $bankAccount);

        $bankAccount->loadMissing('chequeTemplate');
        $requestedMode = strtoupper(trim((string) $request->query('mode', '')));
        $mode = in_array($requestedMode, ChequeTemplate::PRINT_MODES, true) ? $requestedMode : null;

        $data = $service->buildPrintData($bankAccount, null, true, null, $mode);
        $templateImageUrl = $this->resolveImageUrl($bankAccount, null, $data);

        return view('finance.cheque-print', [
            'cheque' => null,
            'bankAccount' => $bankAccount,
            'template' => $bankAccount->chequeTemplate,
            'templateImageUrl' => $templateImageUrl,
            'printPdfUrl' => route('finance.bank-accounts.cheque-test.pdf', [
                'bankAccount' => $bankAccount->bank_account_id,
                'mode' => $data['print_mode'],
            ]),
            'data' => $data,
            'isReprint' => false,
            'printCount' => 0,
        ]);
    }

    public function alignmentTestPdf(Request $request, BankAccount $bankAccount, ChequePrintService $service, ChequePdfService $pdfService)
    {
        $this->authorize('view', $bankAccount);

        $bankAccount->loadMissing('chequeTemplate');
        $requestedMode = strtoupper(trim((string) $request->query('mode', '')));
        $mode = in_array($requestedMode, ChequeTemplate::PRINT_MODES, true) ? $requestedMode : null;

        $data = $service->buildPrintData($bankAccount, null, true, null, $mode);
        $imageAbsolutePath = $this->resolveImageAbsolutePath($bankAccount, null, $data);
        $pdfBytes = $pdfService->renderPdf($data, $imageAbsolutePath);

        return response($pdfBytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "inline; filename=\"bank-{$bankAccount->bank_account_id}-cheque-test.pdf\"",
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function templateAlignmentTest(Request $request, ChequeTemplate $template, ChequePrintService $service)
    {
        $this->authorize('view', $template);

        $requestedMode = strtoupper(trim((string) $request->query('mode', '')));
        $mode = in_array($requestedMode, ChequeTemplate::PRINT_MODES, true) ? $requestedMode : null;

        $data = $service->buildPrintData(null, null, true, $template, $mode);
        $templateImageUrl = $this->resolveImageUrl(null, $template, $data);

        return view('finance.cheque-print', [
            'cheque' => null,
            'bankAccount' => null,
            'template' => $template,
            'templateImageUrl' => $templateImageUrl,
            'printPdfUrl' => route('finance.cheque-templates.test.pdf', [
                'template' => $template->template_id,
                'mode' => $data['print_mode'],
            ]),
            'data' => $data,
            'isReprint' => false,
            'printCount' => 0,
        ]);
    }

    public function templateAlignmentTestPdf(Request $request, ChequeTemplate $template, ChequePrintService $service, ChequePdfService $pdfService)
    {
        $this->authorize('view', $template);

        $requestedMode = strtoupper(trim((string) $request->query('mode', '')));
        $mode = in_array($requestedMode, ChequeTemplate::PRINT_MODES, true) ? $requestedMode : null;

        $data = $service->buildPrintData(null, null, true, $template, $mode);
        $imageAbsolutePath = $this->resolveImageAbsolutePath(null, $template, $data);
        $pdfBytes = $pdfService->renderPdf($data, $imageAbsolutePath);

        return response($pdfBytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "inline; filename=\"template-{$template->template_id}-test.pdf\"",
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function templateImage(Request $request, ChequeTemplate $template)
    {
        $this->authorize('view', $template);

        $path = $template->image_path;
        if (! $path || ! Storage::disk('local')->exists($path)) {
            abort(404);
        }

        return Storage::disk('local')->response($path);
    }

    public function previewScan(Request $request, BankAccount $bankAccount)
    {
        $this->authorize('view', $bankAccount);

        $bankAccount->loadMissing('chequeTemplate');
        if ($bankAccount->chequeTemplate?->image_path && Storage::disk('local')->exists($bankAccount->chequeTemplate->image_path)) {
            return Storage::disk('local')->response($bankAccount->chequeTemplate->image_path);
        }

        $layout = is_array($bankAccount->cheque_layout) ? $bankAccount->cheque_layout : [];
        $path = $layout['scan_path'] ?? null;

        if (! $path || ! Storage::disk('local')->exists($path)) {
            abort(404);
        }

        return Storage::disk('local')->response($path);
    }

    protected function resolveImageUrl(?BankAccount $bankAccount, ?ChequeTemplate $template, array $data): ?string
    {
        if (empty($data['has_image'])) {
            return null;
        }

        $resolvedTemplateId = $data['template_id'] ?? $template?->template_id ?? $bankAccount?->cheque_template_id;
        if ($resolvedTemplateId) {
            return route('finance.cheque-templates.image', $resolvedTemplateId);
        }

        if ($bankAccount) {
            return route('finance.bank-accounts.cheque-scan', $bankAccount->bank_account_id);
        }

        return null;
    }

    protected function resolveImageAbsolutePath(?BankAccount $bankAccount, ?ChequeTemplate $template, array $data): ?string
    {
        if (empty($data['has_image'])) {
            return null;
        }

        $imagePath = $data['image_path']
            ?? $template?->image_path
            ?? $bankAccount?->chequeTemplate?->image_path;

        if ($imagePath && Storage::disk('local')->exists($imagePath)) {
            return Storage::disk('local')->path($imagePath);
        }

        return null;
    }
}
