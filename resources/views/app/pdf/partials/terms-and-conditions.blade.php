{{--
    "Terms & Conditions" block, printed after the bank details on the invoice
    and estimate PDFs. The text is the customer's own (Customers > edit >
    Terms & Conditions) or, when the customer has none, the company default
    (Settings > Customization), shared by getPdfData as `customer_terms`.
    Line breaks are kept; nothing is printed when there is neither.
--}}
@if (filled($customer_terms ?? null))
    <div style="padding-top: 24px; page-break-inside: avoid;">
        <div class="notes-label" style="width: auto;">
            @lang('pdf_terms_and_conditions')
        </div>
        <div style="word-wrap: break-word;">{!! nl2br(e(trim($customer_terms))) !!}</div>
    </div>
@endif
