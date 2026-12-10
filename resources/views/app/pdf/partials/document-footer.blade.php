{{--
    Closing line, pinned to the bottom edge of every page of the invoice and
    estimate PDFs. The text comes from the company's "document_footer" setting
    (Settings > Customization > Invoices / Estimates), shared by getPdfData.
    Nothing is printed when the setting is empty.

    A fixed element repeats on every page in both dompdf and Chromium. The
    @page bottom margin keeps the document's own content clear of it.
--}}
@if (filled(trim((string) ($document_footer ?? ''))))
    <style>
        @page { margin-bottom: 48px; }
        .document-footer {
            position: fixed;
            left: 0;
            right: 0;
            bottom: -30px;
            text-align: center;
            font-size: 11px;
            color: #595959;
        }
    </style>
    <div class="document-footer">{{ trim((string) $document_footer) }}</div>
@endif
