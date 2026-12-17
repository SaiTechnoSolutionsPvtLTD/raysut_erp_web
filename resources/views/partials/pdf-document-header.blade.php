@php
    $hdrCompany = \App\Models\Company::first();

    $hdrName = $companyName
        ?? ($co['name'] ?? null)
        ?? $hdrCompany?->company_name
        ?? config('company.name', 'RAYSUT MARKETING & SUPPLY CO LLC.');

    $hdrAddress = $companyAddress
        ?? ($co['address'] ?? null)
        ?? $hdrCompany?->address
        ?? config('company.address', 'Way 3508, Muscat Central Industrial Area, Sultanate of Oman');

    $hdrVatNo = $vatNo
        ?? ($co['vat_no'] ?? null)
        ?? config('rmsc.company_vat_no', config('company.vat_no', 'OM1100000001'));

    $hdrPhone = $phone ?? ($co['phone'] ?? config('company.phone', ''));
    $hdrEmail = $email ?? ($co['email'] ?? config('company.email', ''));

    $hdrLogo = $logoUrl ?? null;
    if (! $hdrLogo && ! empty($embedLogoDataUri ?? false)) {
        $fullLogoPath = public_path('images/rmsc-logo-full.jpg');
        if (is_file($fullLogoPath) && is_readable($fullLogoPath)) {
            $rawLogo = @file_get_contents($fullLogoPath);
            if ($rawLogo !== false) {
                $hdrLogo = 'data:image/jpeg;base64,' . base64_encode($rawLogo);
            }
        }
    }
    if (! $hdrLogo) {
        $hdrLogo = $logoDataUri ?? null;
    }
    if (! $hdrLogo && is_file(public_path('images/rmsc-logo-full.jpg'))) {
        $hdrLogo = asset('images/rmsc-logo-full.jpg');
    }
@endphp

@if(! empty($includeHeaderStyles ?? false))
    <style>
        .doc-hdr-box { width: 100%; border-collapse: collapse; border: 1px solid #000; }
        .doc-hdr-box td { padding: 7px 10px; vertical-align: middle; }
        .doc-hdr-name { font-size: 13pt; font-weight: bold; color: #000; margin: 0 0 2px 0; }
        .doc-hdr-line { font-size: 8pt; line-height: 1.4; color: #000; }
        .doc-hdr-logo { width: 170px; text-align: right; vertical-align: middle; }
        .doc-hdr-logo img { max-width: 150px; max-height: 62px; }
        .doc-hdr-title { background: #E5E5E5; border: 1px solid #000; border-top: 0; text-align: center;
                         font-size: 11pt; font-weight: bold; color: #000; padding: 5px 8px;
                         text-transform: uppercase; margin-bottom: 8px; }
        .doc-hdr-sub { display: block; font-size: 7.5pt; font-weight: normal; color: #1e293b; text-transform: none; margin-top: 1px; }
    </style>
@endif

<table class="{{ ! empty($useLncClasses ?? false) ? 'lnc-head box' : 'doc-hdr-box' }}">
    <tr>
        <td>
            <div class="{{ ! empty($useLncClasses ?? false) ? 'lnc-co-name' : 'doc-hdr-name' }}">{{ $hdrName }}</div>
            <div class="{{ ! empty($useLncClasses ?? false) ? 'lnc-co-line' : 'doc-hdr-line' }}">{{ $hdrAddress }}</div>
            <div class="{{ ! empty($useLncClasses ?? false) ? 'lnc-co-line' : 'doc-hdr-line' }}">VAT No: {{ $hdrVatNo }}</div>
            @if(! empty($hdrPhone))
                <div class="{{ ! empty($useLncClasses ?? false) ? 'lnc-co-line' : 'doc-hdr-line' }}">Phone: {{ $hdrPhone }}</div>
            @endif
            @if(! empty($hdrEmail))
                <div class="{{ ! empty($useLncClasses ?? false) ? 'lnc-co-line' : 'doc-hdr-line' }}">Email: {{ $hdrEmail }}</div>
            @endif
        </td>
        <td class="{{ ! empty($useLncClasses ?? false) ? 'lnc-logo' : 'doc-hdr-logo' }}" style="width: 190px;">
            @if(! empty($hdrLogo))
                <img src="{{ $hdrLogo }}" alt="Company Logo" @if(! empty($useLncClasses ?? false)) onerror="this.style.display='none'" @endif>
            @endif
        </td>
    </tr>
</table>

@if(! empty($docTitle))
    <div class="{{ ! empty($useLncClasses ?? false) ? 'lnc-title' : 'doc-hdr-title' }}">
        {{ $docTitle }}
        @if(! empty($docSubtitle))
            <span class="doc-hdr-sub">{{ $docSubtitle }}</span>
        @endif
    </div>
@endif
