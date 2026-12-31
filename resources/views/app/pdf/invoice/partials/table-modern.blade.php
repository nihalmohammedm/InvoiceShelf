@php
    $currency = $invoice->customer->currency;
    $perItemTax = $invoice->tax_per_item === 'YES';
    $documentTaxes = $perItemTax ? $taxes : $invoice->taxes;
    $showTaxColumn = $perItemTax || $documentTaxes->isNotEmpty();
    $taxRate = fn ($tax) => $tax->calculation_type === 'fixed'
        ? format_money_pdf($tax->fixed_amount, $currency)
        : e(($tax->percent + 0).'%');
    // What a document-level tax was charged on.
    $taxable = $invoice->sub_total - $invoice->discount_val - ($invoice->tax_included ? $invoice->tax : 0);
@endphp
<div class="items-table-inset">
<table width="100%" class="items-table" cellspacing="0" border="0">
    <tr>
        <th width="40%" class="first-cell text-left">@lang('pdf_description_label')</th>
        @foreach($customFields as $field)
            <th class="text-right">{{ $field->label }}</th>
        @endforeach
        <th class="text-right">@lang('pdf_qty_label')</th>
        <th class="text-right">@lang('pdf_unit_price_label')</th>
        @if($invoice->discount_per_item === 'YES')
            <th class="text-right">@lang('pdf_discount_label')</th>
        @endif
        @if($showTaxColumn)
            <th class="text-right">@lang('pdf_tax_label')</th>
        @endif
        <th class="text-right">@lang('pdf_amount_label')</th>
    </tr>
    @foreach ($invoice->items as $item)
        @include('app.pdf.partials.item-section', ['columns' => 4 + count($customFields) + ($invoice->discount_per_item === 'YES' ? 1 : 0) + ($showTaxColumn ? 1 : 0)])
        <tr>
            <td class="first-cell text-left">
                {{ $item->name }}
                @if($item->description)
                    <span class="item-description">{!! nl2br(e($item->description)) !!}</span>
                @endif
            </td>
            @foreach($customFields as $field)
                <td class="text-right">{{ $item->getFormattedCustomFieldValueBySlug($field->slug) }}</td>
            @endforeach
            <td class="text-right">{{ $item->quantity + 0 }} {{ $item->unit_name }}</td>
            <td class="text-right">{!! format_money_pdf($item->price, $currency) !!}</td>
            @if($invoice->discount_per_item === 'YES')
                <td class="text-right">
                    @if($item->discount_type === 'fixed')
                        {!! format_money_pdf($item->discount_val, $currency) !!}
                    @else
                        {{ $item->discount + 0 }}%
                    @endif
                </td>
            @endif
            @if($showTaxColumn)
                <td class="text-right">{!! ($perItemTax ? $item->taxes : $documentTaxes)->map($taxRate)->implode(', ') !!}</td>
            @endif
            <td class="text-right">{!! format_money_pdf($item->total, $currency) !!}</td>
        </tr>
    @endforeach
</table>
</div>

<div class="total-display-container">
<table width="100%" cellspacing="0" border="0"><tr>
<td valign="top" width="52%" style="padding: 14px 28px 0 0;">
    @include('app.pdf.partials.notes-block')
</td>
<td valign="top">
    <table class="total-display-table" cellspacing="0" border="0">
        <tr>
            <td class="total-cell text-left">@lang('pdf_subtotal')</td>
            <td class="total-cell text-right">{!! format_money_pdf($invoice->sub_total, $currency) !!}</td>
        </tr>
        @if($invoice->discount_per_item === 'NO' && $invoice->discount > 0)
            <tr>
                <td class="total-cell text-left">
                    @lang('pdf_discount_label')@if($invoice->discount_type === 'percentage') ({{ $invoice->discount + 0 }}%)@endif
                </td>
                <td class="total-cell text-right">{!! format_money_pdf($invoice->discount_val, $currency) !!}</td>
            </tr>
        @endif
        @if($documentTaxes->isNotEmpty())
            <tr>
                <td class="total-cell text-left">@lang('pdf_total_excluding_tax')</td>
                <td class="total-cell text-right">{!! format_money_pdf($perItemTax ? $invoice->total - $invoice->tax : $taxable, $currency) !!}</td>
            </tr>
        @endif
        @foreach ($documentTaxes as $tax)
            <tr>
                <td class="total-cell text-left">
                    @if(! $perItemTax && $tax->calculation_type !== 'fixed' && ! $tax->compound_tax)
                        {{ $tax->name }} ({!! __('pdf_tax_on', ['rate' => $taxRate($tax), 'amount' => format_money_pdf($taxable, $currency)]) !!})
                    @else
                        {{ $tax->name }} ({!! $taxRate($tax) !!})
                    @endif
                </td>
                <td class="total-cell text-right">{!! format_money_pdf($tax->amount, $currency) !!}</td>
            </tr>
        @endforeach
        <tr>
            <td class="total-cell text-left">@lang('pdf_total')</td>
            <td class="total-cell text-right">{!! format_money_pdf($invoice->total, $currency) !!}</td>
        </tr>
        @php
            $creditedTotal = $invoice->relationLoaded('creditNotes') ? -(int) $invoice->creditNotes->sum('total') : 0;
            $amountPaid = (int) $invoice->total - (int) $invoice->due_amount - $creditedTotal;
            $baseCurrency = $invoice->companyCurrencyWhenForeign();
        @endphp
        @if($creditedTotal > 0)
            <tr>
                <td class="total-cell text-left">@lang('pdf_amount_credited')</td>
                <td class="total-cell text-right">{!! format_money_pdf($creditedTotal, $currency) !!}</td>
            </tr>
        @endif
        @if($amountPaid > 0)
            <tr>
                <td class="total-cell text-left">@lang('pdf_amount_paid')</td>
                <td class="total-cell text-right">{!! format_money_pdf($amountPaid, $currency) !!}</td>
            </tr>
        @endif
        @unless($invoice->isCreditNote())
            <tr class="amount-due">
                <td class="total-cell text-left">@lang('pdf_amount_due')</td>
                <td class="total-cell text-right">{!! format_money_pdf($invoice->due_amount, $currency) !!} {{ $currency->code }}</td>
            </tr>
        @endunless
        @if($baseCurrency)
            <tr>
                <td></td>
                <td class="text-right" style="color: #6b7280;">&asymp; {!! format_money_pdf($invoice->base_total, $baseCurrency) !!}</td>
            </tr>
        @endif
    </table>
</td>
</tr></table>
</div>
