<?php

namespace App\Http\Controllers\Finance\Concerns;

use App\Models\Branch;
use App\Models\Company;
use App\Services\ArLedgerService;
use Illuminate\Http\Request;

trait ResolvesFinanceReportContext
{
    /**
     * Resolve accessible branch IDs for the authenticated user and abort with 403
     * if an unauthorized branch_id filter was supplied or the user has zero branch access.
     *
     * @return array{branchIds: array<int, int>|null, requestedBranchId: ?int, branchLabel: string}
     */
    protected function resolveReportBranchScope(Request $request, ArLedgerService $arLedgerService): array
    {
        $user = $request->user();
        $requestedBranchId = $request->filled('branch_id') ? $request->integer('branch_id') : null;

        if ($requestedBranchId !== null && $requestedBranchId <= 0) {
            $requestedBranchId = null;
        }

        $branchIds = $arLedgerService->resolveAccessibleBranchIds($user, $requestedBranchId);

        if ($branchIds !== null && empty($branchIds)) {
            abort(403, 'You do not have access to the selected branch.');
        }

        $branchLabel = 'All Accessible Branches';
        if ($requestedBranchId !== null) {
            $branch = Branch::find($requestedBranchId);
            $branchLabel = $branch ? "{$branch->branch_code} — {$branch->branch_name}" : "Branch #{$requestedBranchId}";
        } elseif (is_array($branchIds) && count($branchIds) === 1) {
            $branch = Branch::find($branchIds[0]);
            if ($branch) {
                $branchLabel = "{$branch->branch_code} — {$branch->branch_name}";
            }
        }

        return [
            'branchIds' => $branchIds,
            'requestedBranchId' => $requestedBranchId,
            'branchLabel' => $branchLabel,
        ];
    }

    /**
     * Resolve company profile name and embedded base64 logo data URI for DomPDF templates.
     *
     * @return array{companyName: string, logoDataUri: ?string, companyAddress: ?string}
     */
    protected function resolveCompanyHeader(): array
    {
        $company = Company::first();
        $companyName = $company?->company_name ?: config('app.name', 'RMSC ERP');

        $candidates = [];
        if ($company && ! empty($company->logo_path)) {
            $rel = ltrim((string) $company->logo_path, '/');
            $candidates[] = public_path($rel);
            $candidates[] = storage_path('app/public/' . $rel);
            if (str_starts_with($rel, 'storage/')) {
                $candidates[] = storage_path('app/public/' . substr($rel, strlen('storage/')));
            }
        }
        $candidates[] = public_path('images/rmsc-logo-mark-square.png');

        $logoDataUri = null;
        foreach ($candidates as $path) {
            if (is_string($path) && is_file($path) && is_readable($path)) {
                $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION)) ?: 'png';
                $mime = match ($ext) {
                    'jpg', 'jpeg' => 'image/jpeg',
                    'gif' => 'image/gif',
                    'webp' => 'image/webp',
                    'svg' => 'image/svg+xml',
                    default => 'image/png',
                };
                $raw = @file_get_contents($path);
                if ($raw !== false) {
                    $logoDataUri = "data:{$mime};base64," . base64_encode($raw);
                    break;
                }
            }
        }

        return [
            'companyName' => $companyName,
            'logoDataUri' => $logoDataUri,
            'companyAddress' => $company?->address,
        ];
    }
}
