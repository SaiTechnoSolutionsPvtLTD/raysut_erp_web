@props([
    'product' => null,
    'baseQty' => 0,
    'compact' => false,
])

@php
    $intBaseQty = (int) round((float) $baseQty);
    $res = \App\Support\QuantityFormatter::breakdown($intBaseQty, $product);
    $cartons = (int) round((float) ($res['cartons'] ?? 0));
    $loose = (int) round((float) ($res['loose'] ?? 0));
    $base = (int) round((float) ($res['base'] ?? $intBaseQty));
@endphp

@if($compact)
    <span {{ $attributes->merge(['class' => 'font-mono text-xs']) }}>
        {{ \App\Support\QuantityFormatter::formatCompact($intBaseQty, $product) }}
    </span>
@else
    @if($res['has_carton'])
        <span {{ $attributes->merge(['class' => 'font-mono text-xs inline-flex items-center gap-1']) }}>
            @if($cartons > 0 && $loose > 0)
                <span class="font-bold text-slate-800">{{ number_format($cartons, 0) }} {{ $res['carton_uom']?->uom_code === 'CSE' ? 'CSE' : 'CTN' }}</span>
                <span class="text-slate-400 font-normal">+</span>
                <span class="font-semibold text-slate-700">{{ number_format($loose, 0) }} {{ $res['base_uom']?->uom_code ?? 'NOS' }}</span>
                <span class="text-slate-400 text-[10px]">({{ number_format($base, 0) }} {{ $res['base_uom']?->uom_code ?? 'NOS' }})</span>
            @elseif($cartons > 0)
                <span class="font-bold text-slate-800">{{ number_format($cartons, 0) }} {{ $res['carton_uom']?->uom_code === 'CSE' ? 'CSE' : 'CTN' }}</span>
                <span class="text-slate-400 text-[10px]">({{ number_format($base, 0) }} {{ $res['base_uom']?->uom_code ?? 'NOS' }})</span>
            @else
                <span class="font-semibold text-slate-700">{{ number_format($loose, 0) }} {{ $res['base_uom']?->uom_code ?? 'NOS' }}</span>
            @endif
        </span>
    @else
        <span {{ $attributes->merge(['class' => 'font-mono text-xs font-semibold text-slate-700']) }}>
            {{ number_format($intBaseQty, 0) }} {{ $res['base_uom']?->uom_code ?? 'NOS' }}
        </span>
    @endif
@endif
