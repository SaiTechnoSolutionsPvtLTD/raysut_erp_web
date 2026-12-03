@extends('finance.pdf.layout')

@section('content')
    @php
        $grandDebit = (float) $vouchers->sum(fn ($v) => $v->lines->sum('debit'));
        $grandCredit = (float) $vouchers->sum(fn ($v) => $v->lines->sum('credit'));
    @endphp

    <table class="meta-box">
        <tr>
            <td style="width: 24%;">
                <span class="meta-lbl">Report Period</span>
                <span class="meta-val mono">{{ $from }} to {{ $to }}</span>
            </td>
            <td style="width: 22%;">
                <span class="meta-lbl">Voucher Type</span>
                <span class="meta-val">{{ $typeLabel }}</span>
            </td>
            <td style="width: 18%;">
                <span class="meta-lbl">Status</span>
                <span class="meta-val">{{ $statusLabel }}</span>
            </td>
            <td style="width: 18%;">
                <span class="meta-lbl">Vouchers</span>
                <span class="meta-val mono">{{ $totalMatching ?? $vouchers->count() }}</span>
            </td>
            <td style="width: 18%;">
                <span class="meta-lbl">Total Debit / Credit ({{ $baseCode }})</span>
                <span class="meta-val mono">{{ number_format($grandDebit, 3) }}</span>
            </td>
        </tr>
    </table>

    @if(! empty($isTruncated))
        <div style="margin-bottom: 8px; padding: 5px 8px; background: #fffbeb; border: 1px solid #fcd34d; color: #92400e; font-size: 8pt; font-weight: bold;">
            Showing first {{ number_format((int) ($screenLimit ?? 2000)) }} of {{ number_format((int) $totalMatching) }}, narrow the filters.
        </div>
    @endif

    @forelse($vouchers as $voucher)
        @php
            $src = strtoupper((string) ($voucher->source_type ?: 'MANUAL'));
            $vTypeLabel = $sourceLabels[$src] ?? $src;
            $voucherNo = $voucher->journal_number ?: ('DRAFT #' . $voucher->journal_id);
            $creator = $voucher->creator?->full_name ?: $voucher->creator?->username ?: 'System';
            $vDr = (float) $voucher->lines->sum('debit');
            $vCr = (float) $voucher->lines->sum('credit');
        @endphp

        <div style="border: 1px solid #cbd5e1; margin-bottom: 10px; page-break-inside: avoid;">
            <table style="width: 100%; border-collapse: collapse; background: #f8fafc; border-bottom: 1px solid #cbd5e1;">
                <tr>
                    <td style="padding: 5px 8px; font-size: 8pt;">
                        <strong class="mono">{{ $voucherNo }}</strong>
                        &nbsp;|&nbsp; Date: <span class="mono">{{ $voucher->journal_date?->toDateString() }}</span>
                        &nbsp;|&nbsp; {{ $vTypeLabel }}
                        &nbsp;|&nbsp; <strong class="{{ $voucher->status === 'REVERSED' ? 'overdue' : '' }}">{{ $voucher->status }}</strong>
                        @if($voucher->branch)
                            &nbsp;|&nbsp; {{ $voucher->branch->branch_name }}
                        @endif
                    </td>
                    <td style="padding: 5px 8px; font-size: 8pt; text-align: right; color: #475569;">
                        By: <strong>{{ $creator }}</strong>
                    </td>
                </tr>
                @if($voucher->narration)
                    <tr>
                        <td colspan="2" style="padding: 3px 8px 5px; font-size: 7.5pt; color: #334155; border-top: 1px solid #e2e8f0;">
                            {{ $voucher->narration }}
                        </td>
                    </tr>
                @endif
            </table>

            <table class="data-tbl" style="margin-top: 0;">
                <thead>
                    <tr>
                        <th style="width: 8%;">Code</th>
                        <th style="width: 22%;">Account Name</th>
                        <th style="width: 24%;">Line Narration</th>
                        <th style="width: 6%;">Curr</th>
                        <th class="r" style="width: 10%;">Foreign Amt</th>
                        <th class="r" style="width: 10%;">Rate</th>
                        <th class="r" style="width: 10%;">Debit ({{ $baseCode }})</th>
                        <th class="r" style="width: 10%;">Credit ({{ $baseCode }})</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($voucher->lines as $line)
                        @php
                            $curr = strtoupper((string) ($line->currency_code ?: $baseCode));
                            $isForeign = $curr !== $baseCode;
                            $fAmt = (float) ($line->foreign_debit ?? 0) > 0
                                ? (float) $line->foreign_debit
                                : (float) ($line->foreign_credit ?? 0);
                        @endphp
                        <tr>
                            <td class="mono">{{ $line->account?->account_code }}</td>
                            <td>{{ $line->account?->account_name }}</td>
                            <td>{{ $line->narration ?: '—' }}</td>
                            <td class="mono">{{ $curr }}</td>
                            <td class="r mono">{{ $isForeign ? number_format($fAmt, 3) : '—' }}</td>
                            <td class="r mono">{{ $isForeign ? number_format((float) ($line->exchange_rate ?? 1), 6) : '1.000000' }}</td>
                            <td class="r mono">{{ number_format((float) $line->debit, 3) }}</td>
                            <td class="r mono">{{ number_format((float) $line->credit, 3) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="6" class="r">Voucher Total</td>
                        <td class="r mono">{{ number_format($vDr, 3) }}</td>
                        <td class="r mono">{{ number_format($vCr, 3) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    @empty
        <table class="data-tbl">
            <tr>
                <td class="empty-row">No vouchers match the selected date range and filters.</td>
            </tr>
        </table>
    @endforelse
@endsection
