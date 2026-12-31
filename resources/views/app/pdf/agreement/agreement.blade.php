<!DOCTYPE html>
<html>

<head>
    <title>@lang('agreement_pdf_label') - {{ $agreement->agreement_number }}</title>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />

@include("app.pdf.partials.fonts")
@include('agreements.partials.styles', ['web' => false])
{{-- The letterhead and footer sit in the page margins. dompdf repeats a fixed element on every page; Chromium would print it over the text, so it gets agreement_header and agreement_footer instead. --}}
@php($fixedLetterhead = config('pdf.driver') !== 'gotenberg')
@if ($fixedLetterhead)
<style type="text/css">
    .page-header { position: fixed; top: -32mm; left: 0; right: 0; height: 28mm; overflow: hidden; }
    .page-footer { position: fixed; bottom: -19mm; left: 0; right: 0; height: 14mm; overflow: hidden; }
</style>
@endif
</head>

<body style="margin: 0;">
    @if ($fixedLetterhead)
        <div class="page-header">@include('agreements.partials.letterhead', ['ink' => ['heading' => '#111827', 'muted' => '#6b7280', 'rule' => '#111827']])</div>
        <div class="page-footer">@include('agreements.partials.page-footer', ['pageNumber' => ''])</div>
    @endif
    @include('agreements.partials.document', ['web' => false])
</body>

</html>
