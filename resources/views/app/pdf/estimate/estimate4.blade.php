<!DOCTYPE html>
<html>

<head>
    <title>@lang('pdf_estimate_label') - {{ $estimate->estimate_number }}</title>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />

@include("app.pdf.partials.fonts")

    <style type="text/css">
        body {
            margin: 0px;
            font-size: 12px;
            line-height: 17px;
            color: #1a1a1a;
        }

        table {
            border-collapse: collapse;
        }

        .header-container {
            position: relative;
            padding: 30px 36px 0;
        }

        .document-title {
            font-size: 24px;
            line-height: 30px;
            font-weight: bold;
            vertical-align: top;
        }

        .header-logo {
            height: 36px;
        }

        .header-company-name {
            margin: 0;
            font-size: 18px;
        }

        .details {
            margin: 18px 36px 0;
        }

        .details td {
            padding: 0 18px 2px 0;
            vertical-align: top;
        }

        .attribute-label {
            white-space: nowrap;
        }

        .attribute-value {
            text-align: left;
        }

        .details .emphasis td {
            font-weight: bold;
        }

        .parties {
            padding: 0 36px;
            margin-top: 24px;
        }

        .parties-inner {
            width: 100%;
            table-layout: fixed;
        }

        .parties-inner td {
            vertical-align: top;
            padding: 0 16px 0 0;
            word-wrap: break-word;
        }

        .parties-inner h3 {
            margin: 0 0 6px;
            font-size: 12px;
            line-height: 17px;
        }

        .headline {
            margin: 30px 36px 0;
            font-size: 20px;
            line-height: 26px;
            font-weight: bold;
        }

        .items-table-wrapper {
            padding-top: 30px;
            padding-bottom: 10px;
        }

        .items-table-inset {
            padding-left: 36px;
            padding-right: 36px;
        }

        .items-table {
            page-break-before: avoid;
            page-break-after: auto;
        }

        .items-table th {
            font-size: 10px;
            font-weight: normal;
            padding: 0 0 8px 12px;
            border-bottom: 1.5px solid #000000;
        }

        .items-table td {
            padding: 8px 0 4px 12px;
            vertical-align: top;
        }

        .items-table .first-cell {
            padding-left: 0;
        }

        .items-table .text-left,
        .total-display-table .text-left {
            text-align: left;
        }

        .items-table .text-right,
        .total-display-table .text-right {
            text-align: right;
        }

        .item-description {
            display: block;
            color: #404040;
        }

        .total-display-container {
            padding: 0 36px;
        }

        .total-display-table {
            width: 100%;
            margin-top: 14px;
            page-break-inside: avoid;
        }

        .total-display-table .total-cell {
            border-top: 1px solid #e5e5e5;
            padding: 3px 0;
        }

        .total-display-table .amount-due td {
            font-weight: bold;
        }

        .notes {
            margin: 30px 36px 0;
        }

        .notes-label {
            font-weight: bold;
            padding-bottom: 4px;
        }

        .reference-footer {
            position: fixed;
            left: 36px;
            right: 36px;
            bottom: -24px;
            padding-top: 8px;
            border-top: 1px solid #e5e5e5;
            font-size: 10px;
        }
    </style>

</head>

<body>
    @php
        $currency = $estimate->customer->currency;
        $money = fn ($amount) => format_money_pdf($amount, $currency).' '.e($currency->code);

        $headline = $estimate->expiry_date
            ? __('pdf_headline_valid_until', ['amount' => $money($estimate->total), 'date' => e($estimate->formattedExpiryDate)])
            : $money($estimate->total);
    @endphp

    <div class="header-container">
        <table width="100%">
            <tr>
                <td class="document-title">@lang('pdf_estimate_label')</td>
                <td style="text-align: right; vertical-align: top;">
                    @if ($logo)
                        <img class="header-logo" src="{{ \App\Platform\Pdf\Rendering\ImageUtils::toBase64Src($logo) }}" alt="Company Logo">
                    @else
                        <h2 class="header-company-name">{{ $estimate->customer->company->name }}</h2>
                    @endif
                </td>
            </tr>
        </table>
    </div>

    <table class="details">
        <tr class="emphasis">
            <td class="attribute-label">@lang('pdf_estimate_number')</td>
            <td class="attribute-value">{{ $estimate->estimate_number }}</td>
        </tr>
        <tr>
            <td class="attribute-label">@lang('pdf_date_of_issue')</td>
            <td class="attribute-value">{{ $estimate->formattedEstimateDate }}</td>
        </tr>
        @if ($estimate->expiry_date)
        <tr>
            <td class="attribute-label">@lang('pdf_estimate_expire_date')</td>
            <td class="attribute-value">{{ $estimate->formattedExpiryDate }}</td>
        </tr>
        @endif
        @include('app.pdf.partials.document-custom-fields', ['document' => $estimate])
    </table>

    <div class="parties">
        <table class="parties-inner">
            <tr>
                <td>{!! $company_address !!}</td>
                <td>
                    @if ($billing_address && $billing_address !== '<br />')
                        <h3>@lang('pdf_bill_to_heading')</h3>
                        {!! $billing_address !!}
                    @endif
                </td>
                @if ($shipping_address && $shipping_address !== '<br />')
                    <td>
                        <h3>@lang('pdf_ship_to_heading')</h3>
                        {!! $shipping_address !!}
                    </td>
                @endif
            </tr>
        </table>
    </div>

    <div class="headline">{!! $headline !!}</div>

    <div class="items-table-wrapper">
        @include('app.pdf.estimate.partials.table-modern')
    </div>

    <div class="notes">
        @if ($notes)
            <div class="notes-label">@lang('pdf_notes')</div>
            {!! $notes !!}
        @endif

        @include('app.pdf.partials.bank-details')

        @include('app.pdf.partials.terms-and-conditions')
    </div>

    <div class="reference-footer">{{ $estimate->estimate_number }} &middot; {!! $headline !!}</div>

    @include('app.pdf.partials.document-footer')

    {{-- After the shared footer, so these win: it sits below the reference line. --}}
    <style type="text/css">
        @page { margin-bottom: 64px; }
        .document-footer { bottom: -48px; }
    </style>
</body>

</html>
