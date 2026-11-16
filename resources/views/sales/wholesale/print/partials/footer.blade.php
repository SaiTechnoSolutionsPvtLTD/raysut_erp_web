<table class="footer-tbl">
    <tr>
        <td class="f-left">
            @if(($type ?? 'invoice') === 'invoice')
                <div><b>Company Bank Details:</b></div>
                <div>Bank: <b>Bank Muscat SAOG</b> &mdash; Salalah Corporate Branch</div>
                <div>Account Name: <b>Raysut Marketing &amp; Supply Co. LLC</b></div>
                <div>IBAN: <span class="mono bold">OM98BMUS0123456789012345</span> &nbsp;|&nbsp; SWIFT: <span class="mono bold">BMUSOMRX</span></div>
                <div style="margin-top: 4px;"><b>Company VAT Reg. No.:</b> <span class="mono">{{ config('rmsc.company_vat_no', 'OM1100000001') }}</span></div>
                <div style="margin-top: 6px; font-style: italic;">
                    <b>Declaration:</b> We declare that this invoice shows the actual price of the goods described and that all particulars are true and correct.
                </div>
            @elseif(($type ?? 'invoice') === 'quotation')
                <div><b>Terms &amp; Conditions:</b></div>
                <ul style="margin: 2px 0 4px 14px; padding: 0;">
                    <li>This quotation is valid until <b>{{ $validUntil ?? 'the agreed date' }}</b>.</li>
                    <li>Payment terms: <b>{{ $paymentTermsDays ?? 0 }} days</b> from the invoice date.</li>
                    <li>All amounts are in Omani Rial (OMR); VAT is shown per line.</li>
                    <li>Prices are locked into the Sales Order once this quotation is accepted and converted.</li>
                </ul>
                @if(!empty($notes))
                    <div style="margin-top: 4px;"><b>Notes:</b> {{ $notes }}</div>
                @endif
            @elseif(($type ?? 'invoice') === 'delivery_note')
                <div><b>Logistics Remarks &amp; Handling Instructions:</b></div>
                <div style="margin-top: 3px;">
                    {{ $notes ?: 'Goods inspected, verified against Sales Order, and released in sound and merchantable condition.' }}
                </div>
            @endif
        </td>
        <td class="f-right">
            @if(($type ?? 'invoice') === 'invoice')
                <div class="sig-box">
                    <div class="sig-company">for RAYSUT MARKETING &amp; SUPPLY CO LLC.</div>
                    <div class="sig-line">Authorised Signatory</div>
                </div>
            @elseif(($type ?? 'invoice') === 'quotation')
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td style="border: none; width: 50%; text-align: center; vertical-align: top; padding: 0 4px;">
                            <div style="font-weight: bold; font-size: 8.5px; margin-bottom: 35px;">for RAYSUT MARKETING &amp; SUPPLY CO LLC.</div>
                            <div class="sig-line" style="margin: 0 4px;">Authorized Commercial Officer</div>
                        </td>
                        <td style="border: none; width: 50%; text-align: center; vertical-align: top; padding: 0 4px;">
                            <div style="font-weight: bold; font-size: 8.5px; margin-bottom: 35px;">&nbsp;</div>
                            <div class="sig-line" style="margin: 0 4px;">
                                Client Acceptance &amp; Stamp<br>
                                <span style="font-size: 8px; font-weight: normal;">Date: _________________</span>
                            </div>
                        </td>
                    </tr>
                </table>
            @elseif(($type ?? 'invoice') === 'delivery_note')
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td style="border: none; width: 50%; text-align: center; vertical-align: top; padding: 0 4px;">
                            <div style="font-weight: bold; font-size: 8.5px; margin-bottom: 35px;">for RAYSUT MARKETING &amp; SUPPLY CO LLC.</div>
                            <div class="sig-line" style="margin: 0 4px;">Authorized Warehouse Officer</div>
                        </td>
                        <td style="border: none; width: 50%; text-align: center; vertical-align: top; padding: 0 4px;">
                            <div style="font-weight: bold; font-size: 8.5px; margin-bottom: 35px;">&nbsp;</div>
                            <div class="sig-line" style="margin: 0 4px;">
                                Consignee Acceptance &amp; Stamp<br>
                                <span style="font-size: 8px; font-weight: normal;">Received in Good Condition: ________</span>
                            </div>
                        </td>
                    </tr>
                </table>
            @endif
        </td>
    </tr>
</table>
<div class="gen-bar">
    This is a computer generated document &bull; System-generated {{ $docTypeLabel ?? 'Document' }} {{ $docNo ?? '' }} &bull; Printed {{ now()->format('d M Y, H:i') }}
</div>
