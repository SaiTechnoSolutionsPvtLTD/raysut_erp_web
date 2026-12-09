@extends('sales.wholesale.print.layout')

@section('title', 'Bank Reconciliation Statement - BR-' . $reconciliation->id)

@section('back_button')
    @if(Route::has('finance.bank-reconciliation'))
        <a href="{{ route('finance.bank-reconciliation') }}">&larr; Back to Bank Reconciliation</a>
    @endif
@endsection

@section('watermark')
    @if(strtoupper((string) ($reconciliation->status ?? '')) !== 'FINAL')
        <div class="watermark">{{ strtoupper((string) ($reconciliation->status ?: 'DRAFT')) }}</div>
    @endif
@endsection

@section('content')

<style>
    /* Remove layout's grey/blue backdrop around the sheet */
    html, body, *:has(.lnc) { background: #fff !important; min-height: 0 !important; height: auto !important; }
    @media print { html, body, *:has(.lnc) { background: #fff !important; } }
    .lnc, .lnc * { box-sizing: border-box; font-family: Arial, Helvetica, sans-serif; }
    .lnc {
        font-size: 9px; line-height: 1.35; color: #000; background: #fff;
        padding: 10px 14px;
        -webkit-print-color-adjust: exact; print-color-adjust: exact;
    }
    .lnc table { width: 100%; border-collapse: collapse; }
    .lnc td, .lnc th { vertical-align: top; }
    .lnc .r { text-align: right; }
    .lnc .c { text-align: center; }
    .lnc .b { font-weight: 700; }
    .lnc .num { font-variant-numeric: tabular-nums; white-space: nowrap; }
    .lnc .mono { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; }
    .lnc .box { border: 1px solid #000; }

    /* Header */
    .lnc-head td { padding: 8px 10px; }
    .lnc-co-name { font-size: 15px; font-weight: 700; margin-bottom: 3px; }
    .lnc-co-line { font-size: 8.5px; line-height: 1.45; }
    .lnc-logo { text-align: right; vertical-align: middle; }
    .lnc-logo img { max-width: 150px; max-height: 70px; }

    /* Title & Section Bars */
    .lnc-title { background: #E5E5E5; border: 1px solid #000; border-top: 0; text-align: center;
                 font-size: 13px; font-weight: 700; padding: 6px 0; text-transform: uppercase; }
    .lnc-sect { background: #F2F2F2; border: 1px solid #000; border-top: 0;
                font-size: 9px; font-weight: 700; padding: 4px 8px; text-transform: uppercase; }

    /* Meta grid */
    .lnc-meta { border: 1px solid #000; border-top: 0; }
    .lnc-meta > tbody > tr > td { width: 50%; padding: 0; }
    .lnc-meta > tbody > tr > td:first-child { border-right: 1px solid #000; }
    .lnc-kv td { padding: 2.2px 8px; font-size: 8.5px; }
    .lnc-kv td.k { width: 45%; }
    .lnc-kv td.v { font-weight: 700; }

    /* Parties / Details */
    .lnc-parties { border: 1px solid #000; border-top: 0; }
    .lnc-parties > tbody > tr > td { width: 50%; padding: 6px 8px; }
    .lnc-parties > tbody > tr > td:first-child { border-right: 1px solid #000; }
    .lnc-parties .hd { font-weight: 700; font-size: 8.5px; margin-bottom: 4px; text-transform: uppercase; }
    .lnc-parties .nm { font-weight: 700; font-size: 9.5px; margin-bottom: 2px; }

    /* Items / Proof Tables */
    .lnc-items { border: 1px solid #000; border-top: 0; }
    .lnc-items th { border: 1px solid #000; padding: 4.5px 5px; font-size: 8.5px; font-weight: 700; text-align: center; vertical-align: middle; }
    .lnc-items thead tr:first-child th { border-top: 0; }
    .lnc-items thead th:first-child { border-left: 0; }
    .lnc-items thead th:last-child  { border-right: 0; }
    .lnc-items tbody td { padding: 4px 6px; font-size: 8.8px; border-left: 1px solid #000; border-right: 1px solid #000; border-bottom: 1px solid #e5e7eb; }
    .lnc-items tbody tr:last-child td { border-bottom: 0; }
    .lnc-items tbody td:first-child { border-left: 0; }
    .lnc-items tbody td:last-child  { border-right: 0; }
    .lnc-items tbody tr.subtot td { background: #F8FAFC; font-weight: 700; border-top: 1px solid #000; border-bottom: 1px solid #000; }
    .lnc-items tfoot td { border-top: 1px solid #000; padding: 5px 6px; font-weight: 700; font-size: 9px; background: #F8FAFC; }
    .lnc-items tr { page-break-inside: avoid; }

    /* Words + totals */
    .lnc-sum { border: 1px solid #000; border-top: 0; }
    .lnc-sum > tbody > tr > td { padding: 0; }
    .lnc-sum > tbody > tr > td.left  { width: 58%; border-right: 1px solid #000; padding: 6px 8px; }
    .lnc-sum > tbody > tr > td.right { width: 42%; }
    .lnc-words-hd { font-weight: 700; font-size: 8.5px; }
    .lnc-words { font-weight: 700; font-size: 9.5px; margin: 2px 0 8px; }

    .lnc-tot td { padding: 2.8px 8px; font-size: 8.5px; }
    .lnc-tot td.k { text-align: left; }
    .lnc-tot td.v { text-align: right; }
    .lnc-tot tr.grand td { border-top: 1px solid #000; font-weight: 700; font-size: 10px; padding-top: 5px; padding-bottom: 5px; }

    /* Bottom */
    .lnc-sigs { border: 1px solid #000; border-top: 0; }
    .lnc-sigs td { width: 33.33%; padding: 8px 10px; font-size: 8.5px; font-weight: 700; text-align: center; vertical-align: bottom; height: 64px; border-right: 1px solid #000; }
    .lnc-sigs td:last-child { border-right: 0; }
    .lnc-sig-line { border-top: 1px solid #000; padding-top: 4px; text-transform: uppercase; font-size: 8px; }
    .lnc-foot { text-align: center; font-size: 8px; margin-top: 6px; }
    .lnc-good { color: #166534; }
    .lnc-bad { color: #991B1B; }
</style>

@php
    $co = [
        'name'    => $company['name'] ?? config('company.name', 'RAYSUT MARKETING & SUPPLY CO LLC.'),
        'address' => $company['address'] ?? config('company.address', 'Way 3508, Muscat Central Industrial Area, Sultanate of Oman'),
        'vat_no'  => $company['vat_no'] ?? config('rmsc.company_vat_no', config('company.vat_no', 'OM1100000001')),
        'phone'   => config('company.phone', ''),
        'email'   => config('company.email', ''),
    ];
    $logoUrl = $company['logoAssetUrl'] ?? $company['logoDataUri'] ?? null;

    $recNo = 'BR-' . str_pad((string) $reconciliation->id, 5, '0', STR_PAD_LEFT);
    $stmtDateStr = ! empty($snapshot['statement_date'])
        ? \Carbon\Carbon::parse($snapshot['statement_date'])->format('d/m/Y')
        : now()->format('d/m/Y');
    $finalisedAtStr = $reconciliation->finalised_at ? $reconciliation->finalised_at->format('d/m/Y H:i') : '-';
    $glLabel = trim(($reconciliation->bankAccount?->glAccount?->account_code ?? '') . ' — ' . ($reconciliation->bankAccount?->glAccount?->account_name ?? ''), ' —');

    $amountInWords = \App\Support\AmountInWords::inWords(abs((float) $snapshot['statement_balance']), 'OMR');
    if ((float) $snapshot['statement_balance'] < 0) {
        $amountInWords = 'Minus ' . $amountInWords;
    }

    $outstandingRows = $snapshot['outstanding_deposit_rows'];
    $unpresentedRows = $snapshot['unpresented_payment_rows'];
    $clearedRows = $snapshot['cleared_lines'] ?? collect();
    $matchesBook = abs((float) $snapshot['adjusted_bank_balance'] - (float) $snapshot['book_balance']) < 0.0005;
@endphp

<div class="lnc">

    {{-- ===== Header ===== --}}
    <table class="lnc-head box">
        <tr>
            <td>
                <div class="lnc-co-name">{{ $co['name'] }}</div>
                <div class="lnc-co-line">{{ $co['address'] }}</div>
                <div class="lnc-co-line">VAT ID: {{ $co['vat_no'] }}</div>
                @if($co['phone'])<div class="lnc-co-line">Phone: {{ $co['phone'] }}</div>@endif
                @if($co['email'])<div class="lnc-co-line">Email: {{ $co['email'] }}</div>@endif
            </td>
            <td class="lnc-logo" style="width: 190px;">
                @if($logoUrl)
                    <img src="{{ $logoUrl }}" alt="" onerror="this.style.display='none'">
                @endif
            </td>
        </tr>
    </table>

    <div class="lnc-title">Bank Reconciliation Statement</div>

    {{-- ===== Meta grid ===== --}}
    <table class="lnc-meta">
        <tr>
            <td>
                <table class="lnc-kv">
                    <tr><td class="k">Reconciliation No.</td><td class="v mono">{{ $recNo }}</td></tr>
                    <tr><td class="k">Statement Date</td><td class="v num">{{ $stmtDateStr }}</td></tr>
                    <tr><td class="k">Status</td><td class="v">{{ strtoupper((string) $reconciliation->status) }}</td></tr>
                    <tr><td class="k">Currency</td><td class="v">OMR</td></tr>
                </table>
            </td>
            <td>
                <table class="lnc-kv">
                    <tr><td class="k">Bank Name</td><td class="v">{{ $reconciliation->bankAccount?->bank_name ?: '-' }}</td></tr>
                    <tr><td class="k">Account No.</td><td class="v mono">{{ $reconciliation->bankAccount?->account_no ?: '-' }}</td></tr>
                    <tr><td class="k">GL Account</td><td class="v mono">{{ $glLabel ?: '-' }}</td></tr>
                    <tr><td class="k">Proof Status</td><td class="v {{ $snapshot['is_balanced'] ? 'lnc-good' : 'lnc-bad' }}">{{ $snapshot['is_balanced'] ? 'BALANCED' : 'OUT OF BALANCE' }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    {{-- ===== Bank & Audit Info ===== --}}
    <table class="lnc-parties">
        <tr>
            <td>
                <div class="hd">Bank Account Details</div>
                <div class="nm">{{ $reconciliation->bankAccount?->bank_name ?: 'Bank Account' }}</div>
                @if($reconciliation->bankAccount?->branch_name)
                    <div><strong>Branch:</strong> {{ $reconciliation->bankAccount->branch_name }}</div>
                @endif
                @if($reconciliation->bankAccount?->iban)
                    <div><strong>IBAN:</strong> <span class="mono">{{ $reconciliation->bankAccount->iban }}</span></div>
                @endif
                @if($reconciliation->notes)
                    <div><strong>Reference Note:</strong> {{ $reconciliation->notes }}</div>
                @endif
            </td>
            <td>
                <div class="hd">Preparation &amp; Sign-Off</div>
                <div><strong>Prepared By:</strong> {{ $reconciliation->creator?->full_name ?? $reconciliation->creator?->username ?? $generatedBy }}</div>
                <div><strong>Finalised By:</strong> {{ $reconciliation->finaliser?->full_name ?? $reconciliation->finaliser?->username ?? '-' }}</div>
                <div><strong>Finalised At:</strong> <span class="num">{{ $finalisedAtStr }}</span></div>
                <div><strong>As Of Ledger Date:</strong> <span class="mono">{{ $snapshot['statement_date'] }}</span></div>
            </td>
        </tr>
    </table>

    {{-- ===== Reconciliation Summary & Proof ===== --}}
    <div class="lnc-sect">Reconciliation Summary &amp; Balance Proof</div>
    <table class="lnc-items">
        <thead>
            <tr>
                <th style="width: 34px;">Sl<br>No.</th>
                <th style="text-align: left; width: 42%;">Reconciliation Component</th>
                <th style="text-align: left;">Calculation / Basis</th>
                <th style="width: 110px; text-align: right;">Amount (OMR)</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td class="c num">1</td>
                <td class="b">Book Balance (GL Bank Account)</td>
                <td>Ledger closing balance as of {{ $snapshot['statement_date'] }}</td>
                <td class="r b num">{{ number_format((float) $snapshot['book_balance'], 3) }}</td>
            </tr>
            <tr>
                <td class="c num">2</td>
                <td class="b">Statement Closing Balance</td>
                <td>Closing balance per bank statement</td>
                <td class="r b num">{{ number_format((float) $snapshot['statement_balance'], 3) }}</td>
            </tr>
            <tr>
                <td class="c num">3</td>
                <td>Add: Outstanding Deposits</td>
                <td>{{ $outstandingRows->count() }} unticked deposit(s) not yet credited by bank</td>
                <td class="r num lnc-good">+{{ number_format((float) $snapshot['outstanding_deposits'], 3) }}</td>
            </tr>
            <tr>
                <td class="c num">4</td>
                <td>Less: Unpresented Payments</td>
                <td>{{ $unpresentedRows->count() }} unticked cheque / payment(s) not yet presented</td>
                <td class="r num lnc-bad">&minus;{{ number_format((float) $snapshot['unpresented_payments'], 3) }}</td>
            </tr>
            <tr class="subtot">
                <td class="c num">5</td>
                <td>Adjusted Bank Balance</td>
                <td>Statement Balance + Outstanding Deposits &minus; Unpresented Payments (Matches Book: {{ $matchesBook ? 'YES' : 'NO' }})</td>
                <td class="r num">{{ number_format((float) $snapshot['adjusted_bank_balance'], 3) }}</td>
            </tr>
            <tr>
                <td class="c num">6</td>
                <td>Cleared Balance (Reconciled Ledger Total)</td>
                <td>Prior cleared ({{ number_format((float) $snapshot['prior_cleared_balance'], 3) }}) + Ticked ({{ number_format((float) $snapshot['ticked_net'], 3) }})</td>
                <td class="r num">{{ number_format((float) $snapshot['cleared_balance'], 3) }}</td>
            </tr>
        </tbody>
        <tfoot>
            <tr>
                <td colspan="3" class="r">Reconciliation Difference (Statement Balance &minus; Cleared Balance)</td>
                <td class="r num {{ $snapshot['is_balanced'] ? 'lnc-good' : 'lnc-bad' }}">{{ number_format((float) $snapshot['difference'], 3) }}</td>
            </tr>
        </tfoot>
    </table>

    {{-- ===== Words + Key Totals ===== --}}
    <table class="lnc-sum">
        <tr>
            <td class="left">
                <div class="lnc-words-hd">Statement Closing Balance (in words)</div>
                <div class="lnc-words">{{ $amountInWords }}</div>
                <div style="font-size: 8px;">
                    <strong>Cleared Entries This Statement:</strong> {{ $clearedRows->count() }} &bull;
                    <strong>Outstanding Deposits:</strong> {{ $outstandingRows->count() }} &bull;
                    <strong>Unpresented Payments:</strong> {{ $unpresentedRows->count() }}
                </div>
            </td>
            <td class="right">
                <table class="lnc-tot">
                    <tr><td class="k">Book Balance</td><td class="v num">{{ number_format((float) $snapshot['book_balance'], 3) }}</td></tr>
                    <tr><td class="k">Adjusted Bank Balance</td><td class="v num">{{ number_format((float) $snapshot['adjusted_bank_balance'], 3) }}</td></tr>
                    <tr class="grand"><td class="k">Difference</td><td class="v num {{ $snapshot['is_balanced'] ? 'lnc-good' : 'lnc-bad' }}">OMR {{ number_format((float) $snapshot['difference'], 3) }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    {{-- ===== Outstanding Deposits ===== --}}
    <div class="lnc-sect">Outstanding Deposits ({{ $outstandingRows->count() }})</div>
    <table class="lnc-items">
        <thead>
            <tr>
                <th style="width: 34px;">Sl<br>No.</th>
                <th style="width: 72px;">Date</th>
                <th style="width: 110px;">Voucher No.</th>
                <th style="width: 90px;">Cheque No.</th>
                <th style="text-align: left;">Particulars / Narration</th>
                <th style="width: 95px; text-align: right;">Amount (OMR)</th>
            </tr>
        </thead>
        <tbody>
            @forelse($outstandingRows as $idx => $row)
                <tr>
                    <td class="c num">{{ $idx + 1 }}</td>
                    <td class="c mono">{{ $row['journal_date'] }}</td>
                    <td class="c mono">{{ $row['journal_number'] }}</td>
                    <td class="c mono">{{ $row['cheque_no'] ?: '-' }}</td>
                    <td>{{ $row['narration'] ?: '-' }}</td>
                    <td class="r num">{{ number_format((float) $row['debit'], 3) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="c" style="padding: 8px;">No outstanding deposits as of {{ $snapshot['statement_date'] }}.</td></tr>
            @endforelse
        </tbody>
        @if($outstandingRows->isNotEmpty())
            <tfoot>
                <tr>
                    <td colspan="5" class="r">Total Outstanding Deposits (OMR)</td>
                    <td class="r num">{{ number_format((float) $snapshot['outstanding_deposits'], 3) }}</td>
                </tr>
            </tfoot>
        @endif
    </table>

    {{-- ===== Unpresented Payments ===== --}}
    <div class="lnc-sect">Unpresented Payments ({{ $unpresentedRows->count() }})</div>
    <table class="lnc-items">
        <thead>
            <tr>
                <th style="width: 34px;">Sl<br>No.</th>
                <th style="width: 72px;">Date</th>
                <th style="width: 110px;">Voucher No.</th>
                <th style="width: 90px;">Cheque No.</th>
                <th style="text-align: left;">Particulars / Narration</th>
                <th style="width: 95px; text-align: right;">Amount (OMR)</th>
            </tr>
        </thead>
        <tbody>
            @forelse($unpresentedRows as $idx => $row)
                <tr>
                    <td class="c num">{{ $idx + 1 }}</td>
                    <td class="c mono">{{ $row['journal_date'] }}</td>
                    <td class="c mono">{{ $row['journal_number'] }}</td>
                    <td class="c mono">{{ $row['cheque_no'] ?: '-' }}</td>
                    <td>{{ $row['narration'] ?: '-' }}</td>
                    <td class="r num">{{ number_format((float) $row['credit'], 3) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="c" style="padding: 8px;">No unpresented payments as of {{ $snapshot['statement_date'] }}.</td></tr>
            @endforelse
        </tbody>
        @if($unpresentedRows->isNotEmpty())
            <tfoot>
                <tr>
                    <td colspan="5" class="r">Total Unpresented Payments (OMR)</td>
                    <td class="r num">{{ number_format((float) $snapshot['unpresented_payments'], 3) }}</td>
                </tr>
            </tfoot>
        @endif
    </table>

    {{-- ===== Cleared Entries This Statement ===== --}}
    <div class="lnc-sect">Cleared Entries Matched in This Statement ({{ $clearedRows->count() }})</div>
    <table class="lnc-items">
        <thead>
            <tr>
                <th style="width: 34px;">Sl<br>No.</th>
                <th style="width: 72px;">Date</th>
                <th style="width: 110px;">Voucher No.</th>
                <th style="width: 85px;">Cheque No.</th>
                <th style="text-align: left;">Particulars / Narration</th>
                <th style="width: 82px; text-align: right;">Deposit (OMR)</th>
                <th style="width: 82px; text-align: right;">Payment (OMR)</th>
            </tr>
        </thead>
        <tbody>
            @forelse($clearedRows as $idx => $row)
                <tr>
                    <td class="c num">{{ $idx + 1 }}</td>
                    <td class="c mono">{{ $row['journal_date'] }}</td>
                    <td class="c mono">{{ $row['journal_number'] }}</td>
                    <td class="c mono">{{ $row['cheque_no'] ?: '-' }}</td>
                    <td>{{ $row['narration'] ?: '-' }}</td>
                    <td class="r num">{{ (float) $row['debit'] > 0 ? number_format((float) $row['debit'], 3) : '-' }}</td>
                    <td class="r num">{{ (float) $row['credit'] > 0 ? number_format((float) $row['credit'], 3) : '-' }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="c" style="padding: 8px;">No entries ticked in this statement.</td></tr>
            @endforelse
        </tbody>
        @if($clearedRows->isNotEmpty())
            <tfoot>
                <tr>
                    <td colspan="5" class="r">Net Ticked Entries (OMR)</td>
                    <td colspan="2" class="r num">{{ number_format((float) $snapshot['ticked_net'], 3) }}</td>
                </tr>
            </tfoot>
        @endif
    </table>

    {{-- ===== Signatories ===== --}}
    <table class="lnc-sigs">
        <tr>
            <td>
                <div style="font-weight: 400; font-size: 8px; margin-bottom: 28px;">&nbsp;</div>
                <div class="lnc-sig-line">Prepared By ({{ $reconciliation->creator?->full_name ?: $generatedBy }})</div>
            </td>
            <td>
                <div style="font-weight: 400; font-size: 8px; margin-bottom: 28px;">For {{ $co['name'] }}</div>
                <div class="lnc-sig-line">Reviewed By</div>
            </td>
            <td>
                <div style="font-weight: 400; font-size: 8px; margin-bottom: 28px;">&nbsp;</div>
                <div class="lnc-sig-line">Approved / Finalised By</div>
            </td>
        </tr>
    </table>

    <div class="lnc-foot">This is a Computer Generated Statement &bull; {{ $recNo }} &bull; Generated by {{ $generatedBy }} at {{ $generatedAt }}</div>

</div>
@endsection
