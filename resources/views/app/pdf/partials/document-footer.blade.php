{{--
    Closing line, printed once at the very end of the invoice and estimate
    PDFs. The text comes from the company's "document_footer" setting
    (Settings > Customization > Invoices / Estimates), shared by getPdfData.
    Nothing is printed when the setting is empty.
--}}
@if (filled(trim((string) ($document_footer ?? ''))))
    <div style="padding: 24px 0 0 0; text-align: center; font-size: 11px; color: #595959; page-break-inside: avoid;">
        {{ trim((string) $document_footer) }}
    </div>
@endif
