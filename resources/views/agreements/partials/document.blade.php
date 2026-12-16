{{-- One agreement as a document: logo, who it is for, the text, and the signature lines. $logoSrc is already safe to print; $body is sanitized by AgreementRenderer. --}}
<div class="agr-doc">
    <div class="agr-header">
        @if ($logoSrc)
            <img class="agr-logo" src="{{ $logoSrc }}" alt="{{ $company->name }}">
        @else
            <div class="agr-brand">{{ $company->name }}</div>
        @endif

        <h1 class="agr-title">{{ $agreement->customer?->name }}</h1>
        <p class="agr-prepared">
            {{ $t('agreements.prepared_by', ['company' => $company->name, 'customer' => $agreement->customer?->name ?? '']) }}
            | {{ $agreement->start_date->toDateString() }}@if ($agreement->end_date) – {{ $agreement->end_date->toDateString() }}@endif
        </p>
        <p class="agr-ref">{{ $agreement->agreement_number }} · {{ $agreement->title }}</p>
    </div>

    <div class="agr-body">{!! $body !!}</div>

    <table class="agr-sign">
        <tr>
            <td>
                <div class="label">{{ $t('agreements.client_signature') }}</div>
                @if ($agreement->signed_at)
                    @if ($agreement->signature_image)
                        <img class="signature" src="{{ $agreement->signature_image }}" alt="">
                    @endif
                    <div class="signed">{{ $agreement->signed_name }}</div>
                @endif
                <div class="line">@if ($agreement->signed_at){{ $agreement->signed_at->toDateString() }}@endif</div>
            </td>
            <td class="gap"></td>
            <td class="right">
                @php($signatory = $company->owner?->name)
                <div class="label">{{ $signatory ? $t('agreements.company_signature', ['name' => $signatory, 'company' => $company->name]) : $t('agreements.company_signature_unnamed', ['company' => $company->name]) }}</div>
                @if (! empty($companySignatureSrc))
                    <img class="signature" src="{{ $companySignatureSrc }}" alt="">
                @endif
                <div class="line">{{ $agreement->start_date->toDateString() }}</div>
            </td>
        </tr>
    </table>
</div>
