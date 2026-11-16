@php
    $totalTaxable = 0.0;
    $totalVat = (float) ($vatTotal ?? 0.0);
    foreach ($taxGroups as $g) {
        $totalTaxable += (float) ($g['taxable'] ?? 0.0);
    }
    if ((float) ($packingCharge ?? 0.0) > 0.0) {
        $totalTaxable += (float) $packingCharge;
    }
@endphp
<table class="bottom-tbl">
    <tr>
        <td class="b-left">
            <div class="words-box">
                <div>Amount Chargeable (in words):</div>
                <div class="words-val">{{ \App\Support\AmountInWords::inWords((float) ($grandTotal ?? 0.0)) }}</div>
            </div>
            <table class="hsn-tbl">
                <thead>
                    <tr>
                        <th style="width: 25%;">HSN/SAC</th>
                        <th style="width: 20%;" class="text-right">Taxable Value</th>
                        <th style="width: 15%;" class="text-right">VAT Rate</th>
                        <th style="width: 20%;" class="text-right">VAT Amount</th>
                        <th style="width: 20%;" class="text-right">Total Tax Amount</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($taxGroups as $g)
                        <tr>
                            <td class="mono text-center">{{ $g['hsn'] ?? '-' }}</td>
                            <td class="mono text-right">{{ number_format((float) ($g['taxable'] ?? 0.0), 3) }}</td>
                            <td class="mono text-right">{{ number_format((float) ($g['rate'] ?? 0.0), 1) }}%</td>
                            <td class="mono text-right">{{ number_format((float) ($g['vat_amount'] ?? 0.0), 3) }}</td>
                            <td class="mono text-right bold">{{ number_format((float) ($g['vat_amount'] ?? 0.0), 3) }}</td>
                        </tr>
                    @endforeach
                    @if((float) ($packingCharge ?? 0.0) > 0.0)
                        <tr>
                            <td class="mono text-center">PACKING</td>
                            <td class="mono text-right">{{ number_format((float) $packingCharge, 3) }}</td>
                            <td class="mono text-right">{{ number_format((float) ($packingVatRate ?? 5.0), 1) }}%</td>
                            <td class="mono text-right">{{ number_format((float) ($packingVatAmount ?? 0.0), 3) }}</td>
                            <td class="mono text-right bold">{{ number_format((float) ($packingVatAmount ?? 0.0), 3) }}</td>
                        </tr>
                    @endif
                    <tr style="background-color: #fafafa; font-weight: bold;">
                        <td class="text-right bold">Total</td>
                        <td class="mono text-right bold">{{ number_format($totalTaxable, 3) }}</td>
                        <td class="text-center">-</td>
                        <td class="mono text-right bold">{{ number_format($totalVat, 3) }}</td>
                        <td class="mono text-right bold">{{ number_format($totalVat, 3) }}</td>
                    </tr>
                </tbody>
            </table>
            <div class="tax-words-box">
                Tax Amount (in words): <b>{{ \App\Support\AmountInWords::inWords($totalVat) }}</b>
            </div>
        </td>
        <td class="b-right">
            <table class="totals-tbl">
                <tr>
                    <td class="t-lbl">Subtotal (excl. VAT)</td>
                    <td class="t-val mono">{{ number_format((float) ($subtotal ?? 0.0), 3) }}</td>
                </tr>
                @if((float) ($packingCharge ?? 0.0) > 0.0)
                    <tr>
                        <td class="t-lbl">Other Charges (Packing Charges)</td>
                        <td class="t-val mono">{{ number_format((float) $packingCharge, 3) }}</td>
                    </tr>
                    @if((float) ($packingVatAmount ?? 0.0) > 0.0)
                        <tr>
                            <td class="t-lbl">VAT on Other Charges ({{ number_format((float) ($packingVatRate ?? 5.0), 1) }}%)</td>
                            <td class="t-val mono">{{ number_format((float) $packingVatAmount, 3) }}</td>
                        </tr>
                    @endif
                @endif
                <tr>
                    <td class="t-lbl">Items VAT (5.0%)</td>
                    <td class="t-val mono">{{ number_format((float) ($itemsVat ?? max(0.0, $totalVat - (float) ($packingVatAmount ?? 0.0))), 3) }}</td>
                </tr>
                @if((float) ($packingCharge ?? 0.0) > 0.0)
                    <tr style="font-weight: bold;">
                        <td class="t-lbl">Total VAT</td>
                        <td class="t-val mono">{{ number_format($totalVat, 3) }}</td>
                    </tr>
                @endif
                <tr class="grand-row">
                    <td class="t-lbl">Grand Total (OMR)</td>
                    <td class="t-val mono bold">{{ number_format((float) ($grandTotal ?? 0.0), 3) }}</td>
                </tr>
                @if(isset($balanceDue))
                    <tr>
                        <td class="t-lbl">Balance Due</td>
                        <td class="t-val mono">{{ number_format((float) $balanceDue, 3) }}</td>
                    </tr>
                @endif
                @if(isset($customerOutstanding))
                    <tr>
                        <td class="t-lbl">Customer Outstanding</td>
                        <td class="t-val mono">{{ number_format((float) $customerOutstanding, 3) }}</td>
                    </tr>
                @endif
            </table>
        </td>
    </tr>
</table>
