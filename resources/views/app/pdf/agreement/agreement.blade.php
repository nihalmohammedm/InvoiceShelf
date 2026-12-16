<!DOCTYPE html>
<html>

<head>
    <title>@lang('agreement_pdf_label') - {{ $agreement->agreement_number }}</title>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />

@include("app.pdf.partials.fonts")

    <style type="text/css">
        body { margin: 0; font-size: 13px; color: #1f2937; line-height: 1.5; }
        h1 { font-size: 22px; margin: 4px 0 6px 0; }
        .company { font-size: 14px; font-weight: bold; }
        .meta { color: #6b7280; font-size: 12px; margin-bottom: 24px; }
        .signature { margin-top: 36px; padding-top: 12px; border-top: 1px solid #d1d5db; }
    </style>
</head>

<body>
    <div class="company">{{ $company->name }}</div>
    <h1>{{ $agreement->title }}</h1>
    <div class="meta">
        {{ $agreement->agreement_number }}
        · {{ $agreement->start_date->toDateString() }}@if ($agreement->end_date) – {{ $agreement->end_date->toDateString() }}@endif
    </div>

    {{-- Sanitized by AgreementRenderer; for a signed agreement this is the text that was signed. --}}
    <div>{!! $body !!}</div>

    @if ($agreement->signed_at)
        <div class="signature">
            <strong>@lang('agreement_pdf_signed_by')</strong> {{ $agreement->signed_name }}<br>
            {{ $agreement->signed_at->toDateTimeString() }}
        </div>
    @endif
</body>

</html>
