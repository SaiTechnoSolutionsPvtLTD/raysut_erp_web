@php
    $packingCharge = (float) ($packingCharge ?? 0);
    $packingVatRate = (float) ($packingVatRate ?? 5.0);
    $isPackingManual = (bool) ($isPackingManual ?? false);
    $packingBreakdown = app(\App\Services\LandedCostService::class)->calculatePackingBreakdown($items ?? []);
    $breakdownLines = collect($packingBreakdown['lines'] ?? [])->filter(fn ($l) => ($l['packing_charge'] ?? 0) > 0)->values();
@endphp
@if($packingCharge > 0)
<table class="lnc-items" style="border-top: 0; margin-top: -1px;">
    <thead>
        <tr>
            <th colspan="5" style="text-align: left; background: #E5E5E5; padding: 3px 6px;">Other Charges</th>
            <th style="width: 36px;">per</th>
            <th style="width: 52px;">VAT Rate</th>
            <th style="width: 70px;">Amount</th>
        </tr>
    </thead>
    <tbody>
        @if(!$isPackingManual && $breakdownLines->isNotEmpty())
            @foreach($breakdownLines as $pLine)
                <tr>
                    <td colspan="5">
                        Packing charge &mdash; {{ $pLine['product_name'] }}
                        <span class="sub">({{ rtrim(rtrim(number_format($pLine['quantity'], 2, '.', ''), '0'), '.') }} &divide; {{ rtrim(rtrim(number_format($pLine['carton_factor'], 2, '.', ''), '0'), '.') }} = {{ number_format($pLine['carton_equivalent'], 3) }} CTN &times; {{ number_format($pLine['rate_per_carton'], 3) }}/CTN)</span>
                    </td>
                    <td class="c">CTN</td>
                    <td class="c num">{{ number_format($packingVatRate, 1) }}%</td>
                    <td class="r num">{{ number_format($pLine['packing_charge'], 3) }}</td>
                </tr>
            @endforeach
            @if($breakdownLines->count() > 1)
                <tr>
                    <td colspan="5" class="b">Total Packing charge</td>
                    <td class="c">SUM</td>
                    <td class="c num">{{ number_format($packingVatRate, 1) }}%</td>
                    <td class="r num b">{{ number_format($packingCharge, 3) }}</td>
                </tr>
            @endif
        @else
            <tr>
                <td colspan="5" class="b">Packing charge</td>
                <td class="c">LS</td>
                <td class="c num">{{ number_format($packingVatRate, 1) }}%</td>
                <td class="r num">{{ number_format($packingCharge, 3) }}</td>
            </tr>
        @endif
    </tbody>
</table>
@endif
