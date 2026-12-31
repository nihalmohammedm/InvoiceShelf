{{--
    Bottom of every page: the document's number and headline on the left and the
    company's "document_footer" text on the right, under one rule.

    Expects $reference, $headline (HTML) and $inset, the template's side padding.
    Fixed, so both dompdf and Chromium repeat it on every page; the @page bottom
    margin keeps the document's content clear of it.
--}}
<style>
    @page { margin-bottom: 64px; }
    .reference-footer {
        position: fixed;
        left: {{ $inset }}px;
        right: {{ $inset }}px;
        bottom: -36px;
        padding-top: 8px;
        border-top: 1px solid #e5e5e5;
        font-size: 10px;
        line-height: 15px;
    }
</style>
<div class="reference-footer">
    <table style="width: 100%; border-collapse: collapse;" role="presentation">
        <tr>
            <td style="padding: 0; vertical-align: top; text-align: left; white-space: nowrap; color: #1a1a1a;">{{ $reference }} &middot; {!! $headline !!}</td>
            <td style="padding: 0 0 0 16px; vertical-align: top; text-align: right; color: #595959;">{{ trim((string) ($document_footer ?? '')) }}</td>
        </tr>
    </table>
</div>
