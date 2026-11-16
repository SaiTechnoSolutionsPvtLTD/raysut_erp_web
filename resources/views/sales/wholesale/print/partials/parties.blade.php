<table class="parties-tbl">
    <tr>
        <td>
            <div class="party-head">Consignee (Ship to)</div>
            <div class="party-body">
                <div class="party-name">{{ $consignee['name'] ?? 'N/A' }}</div>
                <div>{{ $consignee['address'] ?? '' }}</div>
                <div><b>VAT No:</b> <b>{{ $consignee['vat_no'] ?? 'NOT REGISTERED' }}</b></div>
                <div><b>Contact Phone:</b> {{ $consignee['phone'] ?? 'N/A' }}</div>
                <div><b>Customer Code:</b> {{ $consignee['code'] ?? 'N/A' }}</div>
                @if(!empty($consignee['destination']))
                    <div><b>Destination:</b> {{ $consignee['destination'] }}</div>
                @endif
            </div>
        </td>
        <td>
            <div class="party-head">Buyer (Bill to)</div>
            <div class="party-body">
                <div class="party-name">{{ $buyer['name'] ?? 'N/A' }}</div>
                <div>{{ $buyer['address'] ?? '' }}</div>
                <div><b>VAT No / Tax ID:</b> <b>{{ $buyer['vat_no'] ?? 'NOT REGISTERED' }}</b></div>
                <div><b>Contact Phone:</b> {{ $buyer['phone'] ?? 'N/A' }}</div>
                <div><b>Customer Code:</b> {{ $buyer['code'] ?? 'N/A' }}</div>
            </div>
        </td>
    </tr>
</table>
