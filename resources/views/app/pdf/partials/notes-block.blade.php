{{--
    Notes, UPI QR, bank details and terms, stacked. Template 4 prints this to
    the left of the totals (see the table-modern partials) so the space beside
    the totals is used instead of left empty.
--}}
@if ($notes)
    <div class="notes-label">@lang('pdf_notes')</div>
    {!! $notes !!}
@endif

@if (isset($invoice))
    @include('app.pdf.partials.upi-payment')
@endif

@include('app.pdf.partials.bank-details')

@include('app.pdf.partials.terms-and-conditions')
