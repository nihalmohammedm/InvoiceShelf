{{-- One agreement as a document: the company's letterhead, who it is for, the text, and the signature lines. $body is sanitized by AgreementRenderer. --}}
<div class="agr-doc">
    {{-- In the PDF the letterhead repeats in the margin of every page instead. --}}
    @if ($web)
        @include('agreements.partials.letterhead', ['ink' => ['heading' => 'var(--color-heading)', 'muted' => 'var(--color-muted)', 'rule' => 'var(--color-heading)']])
    @endif

    <div class="agr-header">
        <h1 class="agr-title">{{ $agreement->customer?->name }}</h1>
        <p class="agr-prepared">
            {{ $t('agreements.prepared_by', ['company' => $company->name, 'customer' => $agreement->customer?->name ?? '']) }}
            | {{ $agreement->start_date->toDateString() }}@if ($agreement->end_date) – {{ $agreement->end_date->toDateString() }}@endif
        </p>
        <p class="agr-ref">{{ $agreement->agreement_number }} · {{ $agreement->title }}</p>
    </div>

    {{-- On paper the closing words stay on the same page as the signatures; a screen has no pages. --}}
    @php([$text, $closing] = $web ? [$body, ''] : \App\Domains\Agreements\Application\AgreementClosing::split($body))
    <div class="agr-body">{!! $text !!}</div>

    <div class="agr-closing">
    @if ($closing !== '')
        <div class="agr-body">{!! $closing !!}</div>
    @endif

    <table class="agr-sign">
        <tr>
            <td>
                @php($signedAt = \App\Domains\Agreements\Application\SignatureStamp::signedAt($agreement))
                <div class="label">{{ $t('agreements.client_signature') }}</div>
                {{-- Both sides get a signing area of the same height, filled from the bottom, so the two signature lines meet. --}}
                <table class="area" cellspacing="0" cellpadding="0"><tr><td>
                    @if ($agreement->signed_at)
                        @if ($agreement->signature_image)
                            <img class="signature stamped" src="{{ $agreement->signature_image }}" alt="{{ $signedAt }}">
                        @endif
                        <div class="signed">{{ $agreement->signed_name }}</div>
                    @endif
                </td></tr></table>
                <div class="line">{{ $signedAt }}</div>
            </td>
            <td class="gap"></td>
            <td class="right">
                {{-- Whoever made the agreement signs for the company; the owner when that person is gone. --}}
                @php($signatory = $agreement->creator?->name ?? $company->owner?->name)
                <div class="label">{{ $t('agreements.company_signatory', ['company' => $company->name]) }}</div>
                <table class="area" cellspacing="0" cellpadding="0"><tr><td>
                    @if (! empty($companySignatureSrc))
                        <img class="signature stamped" src="{{ app(\App\Domains\Agreements\Application\SignatureStamp::class)->stampCompany($companySignatureSrc, $agreement) }}" alt="">
                    @endif
                    @if ($signatory)
                        <div class="signed">{{ $signatory }}</div>
                    @endif
                </td></tr></table>
                <div class="line">{{ \App\Domains\Agreements\Application\SignatureStamp::label($agreement->created_at ?? now(), $agreement->company_id) }}</div>
            </td>
        </tr>
    </table>
    </div>
</div>
