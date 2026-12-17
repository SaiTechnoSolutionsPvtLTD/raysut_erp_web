@php
    $packingCharge = (float) ($packingCharge ?? 0);
    $packingVatRate = (float) ($packingVatRate ?? 5.0);
    $packingVatAmount = (float) ($packingVatAmount ?? 0);
    $isPackingManual = (bool) ($isPackingManual ?? false);
    $packingBreakdown = app(\App\Services\LandedCostService::class)->calculatePackingBreakdown($items ?? []);
    $breakdownLines = collect($packingBreakdown['lines'] ?? [])->filter(fn ($l) => ($l['packing_charge'] ?? 0) > 0)->values();
@endphp
<div class="bg-white rounded-2xl border border-slate-200/80 shadow-xs overflow-hidden">
    <div class="p-4 bg-slate-50 border-b border-slate-100 flex items-center justify-between">
        <h3 class="text-sm font-bold uppercase text-slate-700">Other Charges</h3>
        <span class="text-xs text-slate-400 font-medium">
            @if($isPackingManual)
                Manual packing override
            @else
                Calculated per product &times; carton quantity
            @endif
        </span>
    </div>
    <div class="overflow-x-auto">
        <table class="w-full text-left text-sm text-slate-600">
            <thead class="bg-slate-50/50 text-xs font-bold uppercase text-slate-500 tracking-wider border-b border-slate-100">
                <tr>
                    <th class="py-2.5 px-5">Charge Description</th>
                    <th class="py-2.5 px-5 text-right">Amount (OMR)</th>
                    <th class="py-2.5 px-5 text-right">VAT Rate</th>
                    <th class="py-2.5 px-5 text-right">VAT Amount (OMR)</th>
                    <th class="py-2.5 px-5 text-right">Total (OMR)</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @if($packingCharge > 0)
                    @if(!$isPackingManual && $breakdownLines->isNotEmpty())
                        @foreach($breakdownLines as $pLine)
                            @php
                                $lineVatAmt = round($pLine['packing_charge'] * ($packingVatRate / 100), 3);
                            @endphp
                            <tr>
                                <td class="py-2.5 px-5 text-slate-800">
                                    <span class="font-semibold">Packing &mdash; {{ $pLine['product_name'] }}</span>
                                    <span class="block text-xs font-mono text-slate-500">
                                        {{ rtrim(rtrim(number_format($pLine['quantity'], 2, '.', ''), '0'), '.') }} units &divide;
                                        {{ rtrim(rtrim(number_format($pLine['carton_factor'], 2, '.', ''), '0'), '.') }} =
                                        {{ number_format($pLine['carton_equivalent'], 3) }} CTN &times;
                                        {{ number_format($pLine['rate_per_carton'], 3) }} OMR/CTN
                                    </span>
                                </td>
                                <td class="py-2.5 px-5 text-right font-mono">{{ number_format($pLine['packing_charge'], 3) }}</td>
                                <td class="py-2.5 px-5 text-right font-mono text-slate-500">{{ number_format($packingVatRate, 1) }}%</td>
                                <td class="py-2.5 px-5 text-right font-mono text-slate-500">{{ number_format($lineVatAmt, 3) }}</td>
                                <td class="py-2.5 px-5 text-right font-mono font-semibold text-slate-900">{{ number_format($pLine['packing_charge'] + $lineVatAmt, 3) }}</td>
                            </tr>
                        @endforeach
                    @endif
                    <tr class="bg-slate-50/60">
                        <td class="py-3 px-5 font-semibold text-slate-900">
                            Packing Charges
                            @if($isPackingManual)
                                <span class="text-[10px] font-normal text-slate-400">(Manual Override)</span>
                            @else
                                <span class="text-[10px] font-normal text-amber-700 bg-amber-50 px-1 rounded">(Total &mdash; Product Rate &times; Carton Qty)</span>
                            @endif
                        </td>
                        <td class="py-3 px-5 text-right font-mono font-semibold">{{ number_format($packingCharge, 3) }}</td>
                        <td class="py-3 px-5 text-right font-mono text-slate-500">{{ number_format($packingVatRate, 1) }}%</td>
                        <td class="py-3 px-5 text-right font-mono text-slate-500">{{ number_format($packingVatAmount, 3) }}</td>
                        <td class="py-3 px-5 text-right font-mono font-bold text-slate-900">{{ number_format($packingCharge + $packingVatAmount, 3) }}</td>
                    </tr>
                @else
                    <tr>
                        <td colspan="5" class="py-3 px-5 text-center text-slate-400 text-xs">No additional charges recorded.</td>
                    </tr>
                @endif
            </tbody>
        </table>
    </div>
</div>
