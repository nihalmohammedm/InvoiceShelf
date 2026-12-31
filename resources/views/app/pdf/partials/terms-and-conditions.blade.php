{{--
    "Terms & Conditions" block, printed after the bank details on the invoice
    and estimate PDFs. The text is the customer's own (Customers > edit >
    Terms & Conditions) or, when the customer has none, the company default
    (Settings > Customization), shared by getPdfData as `customer_terms`.
    Markdown is supported (bold, italic, ++underline++, lists, links) and line
    breaks are kept; nothing is printed when there is neither.
--}}
@if (filled($customer_terms ?? null))
    <style>
        .terms-text p { margin: 0 0 6px 0; }
        .terms-text ul, .terms-text ol { margin: 0 0 6px 0; padding-left: 18px; }
    </style>
    <div style="padding-top: 24px; page-break-inside: avoid;">
        <div class="notes-label" style="width: auto;">
            @lang('pdf_terms_and_conditions')
        </div>
        <div class="terms-text" style="word-wrap: break-word;">{!! \App\Support\Formatting\TermsMarkdown::render($customer_terms) !!}</div>
    </div>
@endif
