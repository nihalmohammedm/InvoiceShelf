{{--
    "Bank Details" block, printed at the bottom left of the invoice and
    estimate PDFs, after the notes. Included by invoice3 and estimate3 inside
    their ".notes" container, so it takes the notes' width and the
    "notes-label" heading style.

    The text comes from the company's "bank_details" setting (Settings >
    Customization > Invoices / Estimates), shared by getPdfData. One detail per
    line: "Label: value" prints as two columns, a line without a colon prints
    on its own. Nothing is printed when the setting is empty.
--}}
@php
    $bankDetailRows = collect(preg_split('/\R/', (string) ($bank_details ?? '')))
        ->map(fn ($line) => trim($line))
        ->filter()
        ->map(function ($line) {
            $parts = explode(':', $line, 2);

            return count($parts) === 2 && trim($parts[0]) !== ''
                ? [trim($parts[0]), trim($parts[1])]
                : [null, $line];
        });
@endphp
@if ($bankDetailRows->isNotEmpty())
    <div style="padding-top: 24px; page-break-inside: avoid;">
        <div class="notes-label">
            @lang('pdf_bank_details')
        </div>
        <table style="border-collapse: collapse;" role="presentation">
            @foreach ($bankDetailRows as [$label, $value])
                <tr>
                    @if ($label === null)
                        <td colspan="2" style="padding: 0 0 3px 0; vertical-align: top; color: #040405;">{{ $value }}</td>
                    @else
                        <td style="padding: 0 16px 3px 0; vertical-align: top; white-space: nowrap;">{{ $label }}</td>
                        <td style="padding: 0 0 3px 0; vertical-align: top; color: #040405;">{{ $value }}</td>
                    @endif
                </tr>
            @endforeach
        </table>
    </div>
@endif
