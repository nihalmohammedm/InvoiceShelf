<!DOCTYPE html>
<html>

<head>
    <title>@lang('agreement_pdf_label') - {{ $agreement->agreement_number }}</title>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8" />

@include("app.pdf.partials.fonts")
@include('agreements.partials.styles', ['web' => false])
</head>

<body style="margin: 0;">
    @include('agreements.partials.document', ['logoSrc' => $logoSrc, 'web' => false])
</body>

</html>
