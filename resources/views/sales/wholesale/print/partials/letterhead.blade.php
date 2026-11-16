<table class="letterhead-tbl">
    <tr>
        <td style="width: 65%;">
            <div class="company-title">RAYSUT MARKETING &amp; SUPPLY CO LLC.</div>
            <div class="company-desc">
                {{ \App\Models\Company::first()?->address ?? 'Way 3508, Muscat Central Industrial Area, Sultanate of Oman' }}<br>
                <b>VAT ID:</b> {{ config('rmsc.company_vat_no', 'OM1100000001') }}<br>
                Sultanate of Oman
            </div>
        </td>
        <td style="width: 35%; text-align: right; vertical-align: middle;">
            @php
                $logoPath = public_path('images/rmsc-logo-full.jpg');
                $hasLogo = file_exists($logoPath);
            @endphp
            @if($hasLogo)
                <img class="company-logo" src="{{ asset('images/rmsc-logo-full.jpg') }}" alt="RMSC">
            @else
                <div style="font-weight: 900; font-size: 20px; color: #000; text-align: right;">RMSC</div>
            @endif
        </td>
    </tr>
</table>
