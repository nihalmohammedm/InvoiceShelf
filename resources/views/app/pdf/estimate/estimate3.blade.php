<!DOCTYPE html>
<html>

<head>
    <title>@lang('pdf_estimate_label') - {{ $estimate->estimate_number }}</title>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />

@include("app.pdf.partials.fonts")

    <style type="text/css">
        /* -- Base -- */
        body {
            margin: 0px;
        }

        table {
            border-collapse: collapse;
        }

        hr {
            color: rgba(0, 0, 0, 0.2);
            border: 0.5px solid #EAF1FB;
        }

        /* -- Header -- */

        .header-container {
            position: relative;
            margin-top: 0px;
            width: 100%;
            padding: 20px 30px 0px;
        }

        .header-logo {

            text-transform: capitalize;
            color: #817AE3;
            padding-top: 0px;
        }

        /* -- Company Address -- */

        .company-address-container {
            width: 50%;
            text-transform: capitalize;
            padding-right: 60px;
            margin-bottom: 2px;

        }

        .company-address {
            margin-top: 12px;
            font-size: 12px;
            line-height: 15px;
            color: #595959;
            word-wrap: break-word;
        }

        /* -- Document Title -- */

        .document-title {
            margin: 0;
            padding: 14px 30px 4px;
            font-size: 24px;
            line-height: 30px;
            font-weight: bold;
            color: #0C1C44;
        }

        /* -- Content Wrapper -- */

        .wrapper {
            display: block;
            padding-top: 0px;
            padding-bottom: 20px;
        }

        .customer-address-container {
            display: block;
            float: left;
            width: 45%;
            padding: 10px 0 0 30px;
        }

        /* -- Shipping -- */

        .shipping-address-container {
            float: right;
            display: block;
        }

        .shipping-address-container--left {
            float: left;
            display: block;
            padding-left: 0;
        }

        .shipping-address-label {
            padding-top: 5px;
            font-size: 12px;
            line-height: 18px;
            margin-bottom: 0px;
        }

        .shipping-address-name {
            padding: 0px;
            font-size: 15px;
            line-height: 22px;
            margin: 0px;
            max-width: 160px;
        }

        .shipping-address {
            font-size: 10px;
            line-height: 15px;
            color: #595959;
            margin-top: 5px;
            width: 160px;
            word-wrap: break-word;
        }

        /* -- Billing -- */

        .billing-address-container {
            display: block;
            float: left;
        }

        .billing-address-label {
            padding-top: 5px;
            font-size: 12px;
            line-height: 18px;
            margin-bottom: 0px;
        }

        .billing-address-name {
            padding: 0px;
            font-size: 15px;
            line-height: 22px;
            margin: 0px;
            max-width: 160px;
        }

        .billing-address {
            font-size: 10px;
            line-height: 15px;
            color: #595959;
            margin-top: 5px;
            width: 160px;
            word-wrap: break-word;
        }

        /* -- Estimate Details -- */

        .estimate-details-container {
            display: block;
            float: right;
            padding: 10px 30px 0 0;
        }

        .attribute-label {
            font-size: 12px;
            line-height: 18px;
            text-align: left;
            color: #55547A
        }

        .attribute-value {
            font-size: 12px;
            line-height: 18px;
            text-align: right;
        }

        /* -- Items Table -- */

        /* The items table sets border-collapse: collapse, and padding does not
           apply to a table in that mode. dompdf applies it anyway, Chromium
           follows the spec and drops it, which put the two renderers 22.5pt
           apart on each side. All of the table's spacing lives on this wrapper
           instead -- a plain block, honoured identically by both. Padding rather
           than margin so nothing collapses through it either. */
        .items-table-wrapper {
            padding-top: 30px;
            padding-bottom: 10px;
        }

        .items-table-inset {
            padding-left: 30px;
            padding-right: 30px;
        }

        .items-table {
            page-break-before: avoid;
            page-break-after: auto;
        }

        .items-table hr {
            height: 0.1px;
            margin: 0 30px;
        }

        .item-table-heading {
            font-size: 13.5;
            text-align: center;
            color: rgba(0, 0, 0, 0.85);
            padding: 5px;
            padding-bottom: 10px;
        }

        tr.item-table-heading-row th {
            border-bottom: 0.620315px solid #E8E8E8;
            font-size: 12px;
            line-height: 18px;
        }

        .item-table-heading-row {
            margin-bottom: 10px;
        }

        tr.item-row td {
            font-size: 12px;
            line-height: 18px;
        }

        .item-cell {
            font-size: 13;
            color: #040405;
            text-align: center;
            padding: 5px;
            padding-top: 10px;
            border-color: #d9d9d9;
        }

        .item-description {
            color: #595959;
            font-size: 9px;
            line-height: 12px;
        }

        .item-cell-table-hr {
            margin: 0 30px 0 30px;
        }

        /* -- Total Display Table -- */

        .total-display-container {
            padding: 0 25px;
        }

        /* Totals beside the notes: plain rows divided by thin lines, no boxed Total */
        .total-display-table.total-display-table-side {
            float: right;
            width: 52%;
            border-collapse: collapse;
        }

        .notes.notes-side {
            width: 42%;
            margin-top: 14px;
            margin-left: 30px;
            page-break-inside: auto;
        }

        .total-display-table-side td.total-table-attribute-label,
        .total-display-table-side td.total-table-attribute-value {
            border-left: 0 none !important;
            border-right: 0 none !important;
            border-bottom: 0 none !important;
            border-top: 1px solid #E5E5E5 !important;
            padding: 7px 0 !important;
            font-size: 13px;
            font-weight: normal;
            color: #040405;
        }

        .total-display-table-side td.total-table-attribute-label {
            padding-right: 12px !important;
            width: 55%;
        }

        .total-display-table-side td.total-table-attribute-value {
            text-align: right;
            padding-left: 12px !important;
            width: 45%;
            white-space: nowrap;
        }

        /* the spacer row that used to sit above the boxed Total */
        .total-display-table-side td.py-3 {
            padding: 0 !important;
            border: none !important;
            font-size: 0;
            line-height: 0;
            height: 0;
        }

        .total-display-table {
            box-sizing: border-box;
            page-break-inside: avoid;
            page-break-before: auto;
            page-break-after: auto;
            margin-top: 20px;
            float: right;
            width: auto;

        }

        .total-table-attribute-label {
            font-size: 12px;
            color: #55547A;
            text-align: left;
            padding-left: 10px;
        }

        .total-table-attribute-value {
            font-weight: bold;
            text-align: right;
            font-size: 12px;
            color: #040405;
            padding-right: 10px;
            padding-top: 2px;
            padding-bottom: 2px;
        }

        .total-border-left {
            border: 1px solid #E8E8E8 !important;
            border-right: 0px !important;
            padding-top: 0px;
            padding: 8px !important;
        }

        .total-border-right {
            border: 1px solid #E8E8E8 !important;
            border-left: 0px !important;
            padding-top: 0px;
            padding: 8px !important;
        }

        /* -- Notes -- */

        .notes {
            font-size: 12px;
            color: #595959;
            margin-top: 80px;
            margin-left: 30px;
            width: 442px;
            text-align: left;
            page-break-inside: avoid;
        }

        .notes-label {
            font-size: 15px;
            line-height: 22px;
            letter-spacing: 0.05em;
            color: #040405;
            width: 108px;
            white-space: nowrap;
            height: 19.87px;
            padding-bottom: 10px;
        }

        /* -- Helpers -- */

        .text-primary {
            color: #5851DB;
        }

        .text-center {
            text-align: center
        }

        table .text-left {
            text-align: left;
        }

        table .text-right {
            text-align: right;
        }

        .border-0 {
            border: none;
        }

        .py-2 {
            padding-top: 2px;
            padding-bottom: 2px;
        }

        .py-8 {
            padding-top: 8px;
            padding-bottom: 8px;
        }

        .py-3 {
            padding: 3px 0;
        }

        .pr-20 {
            padding-right: 20px;
        }

        .pr-10 {
            padding-right: 10px;
        }

        .pl-20 {
            padding-left: 20px;
        }

        .pl-10 {
            padding-left: 10px;
        }

        .pl-0 {
            padding-left: 0;
        }

        /* The address formats emit <h3>{NAME}</h3> ahead of the <br>-joined
           lines. Left to the user-agent default its margins differ between
           dompdf and Chromium -- the construct where the two renderers drift
           apart vertically -- and the extra top margin also pushes the company
           column out of line with the Bill to / Ship to columns beside it.
           Pinning both margins fixes the alignment and removes the divergence. */
        .company-address h3,
        .customer-address-container h3,
        .billing-address h3,
        .shipping-address h3 {
            margin-top: 0;
            margin-bottom: 6px;
        }

    </style>

</head>

<body>
    <div class="header-container">
        <table width="100%">
            <tr>
                <td width="50%" class="header-section-left">
                    @if ($logo)
                        <img class="header-logo" style="height:50px" src="{{ \App\Platform\Pdf\Rendering\ImageUtils::toBase64Src($logo) }}" alt="Company Logo">
                    @else
                        <h1 class="header-logo"> {{ $estimate->customer->company->name }} </h1>
                    @endif
                </td>
                <td width="50%" class="text-right company-address-container company-address">
                    {!! $company_address !!}
                </td>
            </tr>
        </table>
    </div>

    <hr class="header-bottom-divider">

    <div class="wrapper">
        <h1 class="document-title">@lang('pdf_quotation_label')</h1>

        <div class="main-content">
            <div class="customer-address-container">
                <div class="billing-address-container billing-address">
                    @if ($billing_address)
                        <b>@lang('pdf_bill_to')</b> <br>
                        {!! $billing_address !!}
                    @endif
                </div>

                <div @if ($estimate->customer->billingaddress) class="shipping-address-container shipping-address" @else class="shipping-address-container--left shipping-address" @endif>
                    @if ($shipping_address)
                        <b>@lang('pdf_ship_to')</b> <br>
                        {!! $shipping_address !!}
                    @endif
                </div>

                <div style="clear: both;"></div>
            </div>

            <div class="estimate-details-container">
                <table>
                    <tr>
                        <td class="attribute-label">@lang('pdf_estimate_number')</td>
                        <td class="attribute-value"> &nbsp;{{ $estimate->estimate_number }}</td>
                    </tr>
                    <tr>
                        <td class="attribute-label">@lang('pdf_estimate_date') </td>
                        <td class="attribute-value"> &nbsp;{{ $estimate->formattedEstimateDate }}</td>
                    </tr>
                    <tr>
                        <td class="attribute-label">@lang('pdf_estimate_expire_date')</td>
                        <td class="attribute-value"> &nbsp;{{ $estimate->formattedExpiryDate }}</td>
                    </tr>
                    @include('app.pdf.partials.document-custom-fields', ['document' => $estimate])
                </table>
            </div>
            <div style="clear: both;"></div>

            <div class="items-table-wrapper">
                {{-- Template 3: notes/bank details/terms beside the totals --}}
                @php($sideNotes = true)
                @include('app.pdf.estimate.partials.table')
            </div>

                {{-- Notes, UPI QR, bank details and terms sit left of the floated totals. They flow
                     as ordinary blocks so a long block can break across pages. --}}
                <div class="notes notes-side">
                    @include('app.pdf.partials.notes-block')
                </div>

        </div>
    </div>
    @include('app.pdf.partials.reference-footer', [
        'reference' => $estimate->estimate_number,
        'headline' => \App\Domains\Sales\Application\DocumentHeadline::for($estimate),
        'inset' => 30,
    ])
</body>

</html>
