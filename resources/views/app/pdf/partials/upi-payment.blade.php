{{--
    "Pay with UPI" block: a QR code of the invoice's UPI payment link, with the
    amount due and the invoice number filled in. Shared by getPdfData as
    `upi_payment` (UpiPayments), which is null unless the company saved a UPI
    ID in Settings and the invoice has a balance left. In INR the amount is
    filled in; in another currency the payer enters it. Included by the three
    invoice templates inside their notes block.

    Inline styles, since dompdf ignores much of a stylesheet.
--}}
@if (! empty($upi_payment))
    <div style="padding-top: 24px; page-break-inside: avoid;">
        <table style="width: 100%; border-collapse: collapse;" role="presentation">
            <tr>
                <td style="vertical-align: top; padding: 0;">
                    <div class="notes-label" style="width: auto;">
                        @lang('pdf_pay_with_upi')
                    </div>
                    <div style="margin-bottom: 6px;">
                        @lang($upi_payment['has_amount'] ? 'pdf_pay_with_upi_description' : 'pdf_pay_with_upi_description_no_amount')
                    </div>
                    <div style="color: #040405;">{{ $upi_payment['id'] }}</div>
                    @if ($upi_payment['name'] !== '')
                        <div>{{ $upi_payment['name'] }}</div>
                    @endif
                </td>
                <td style="width: 96px; vertical-align: top; padding: 0 0 0 16px;">
                    <img src="{{ $upi_payment['qr'] }}" alt="" style="width: 96px; height: 96px;">
                </td>
            </tr>
        </table>
    </div>
@endif
