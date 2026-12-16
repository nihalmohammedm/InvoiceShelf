<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', $locale) }}" dir="{{ in_array(\Illuminate\Support\Str::before(str_replace('-', '_', $locale), '_'), config('invoiceshelf.rtl_languages', []), true) ? 'rtl' : 'ltr' }}">

<head>
    <meta charset="utf-8">
    <title>{{ $agreement->title }} · {{ $company->name }}</title>
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="robots" content="noindex">
    <link rel="icon" type="image/png" sizes="32x32" href="/favicons/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="/favicons/favicon-16x16.png">
    <link rel="shortcut icon" href="/favicons/favicon.ico">
    @foreach ($stylesheets as $stylesheet)
        <link rel="stylesheet" href="{{ $stylesheet }}">
    @endforeach

    <script>
        (function () {
            var theme = localStorage.getItem('theme') || 'system';
            if (theme === 'dark' || (theme === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
                document.documentElement.setAttribute('data-theme', 'dark');
            }
        })();
    </script>
    @include('agreements.partials.styles', ['web' => true])
</head>

{{-- A customer reads and answers an agreement here. Everything typed by people (title, names, the text) is escaped or already sanitized by AgreementRenderer. --}}
<body class="min-h-screen bg-surface-tertiary bg-glass-gradient font-base theme-{{ $theme }}">
    <main class="relative mx-auto flex min-h-screen max-w-3xl flex-col px-3 py-6 sm:px-6 sm:py-10">
        <article class="rounded-xl border border-line-default bg-surface px-4 py-6 shadow-sm sm:px-10 sm:py-10">
            @if ($errors->has('agreement'))
                <div class="mb-6 rounded-lg bg-alert-error-bg px-4 py-3 text-sm text-alert-error-text">
                    {{ $t('errors.'.$errors->first('agreement')) }}
                </div>
            @endif

            @include('agreements.partials.document', ['logoSrc' => $company->logo, 'web' => true])

            <div class="mb-8"></div>

            @if ($agreement->status === 'SIGNED')
                <div class="rounded-lg bg-alert-success-bg px-4 py-3 text-sm text-alert-success-text">
                    {{ $t('agreements.public_signed', ['name' => $agreement->signed_name, 'date' => $agreement->signed_at->toDateString()]) }}
                </div>
            @elseif ($agreement->status === 'DECLINED')
                <div class="rounded-lg bg-alert-warning-bg px-4 py-3 text-sm text-alert-warning-text">
                    {{ $t('agreements.public_declined') }}
                </div>
            @elseif (! $answerable)
                <div class="rounded-lg bg-alert-warning-bg px-4 py-3 text-sm text-alert-warning-text">
                    {{ $t('agreements.public_closed') }}
                </div>
            @else
                <form id="decline-form" method="POST" action="{{ route('agreement.public.decline', ['agreement' => $agreement->unique_hash]) }}">
                    @csrf
                </form>

                <form method="POST" action="{{ route('agreement.public.sign', ['agreement' => $agreement->unique_hash]) }}" class="space-y-4">
                    @csrf

                    <div>
                        <label for="signed_name" class="mb-1 block text-sm font-medium text-heading">{{ $t('agreements.public_name') }}</label>
                        <input id="signed_name" name="signed_name" type="text" required minlength="2" maxlength="255"
                            value="{{ old('signed_name') }}" autocomplete="name"
                            class="w-full rounded-lg px-3 py-2 text-sm text-body bg-surface border field-border">
                        @error('signed_name')
                            <p class="mt-1 text-sm text-alert-error-text">{{ $message }}</p>
                        @enderror
                    </div>

                    @if ($codeNumber)
                        <div>
                            <label for="code" class="mb-1 block text-sm font-medium text-heading">{{ $t('agreements.public_code') }}</label>
                            <p class="mb-2 text-xs text-muted">{{ $t('agreements.public_code_hint', ['number' => $codeNumber]) }}</p>
                            @if (session('code_sent'))
                                <p class="mb-2 text-sm text-alert-success-text">{{ $t('agreements.public_code_sent', ['number' => $codeNumber]) }}</p>
                            @endif
                            <div class="flex flex-col gap-2 sm:flex-row">
                                <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]*"
                                    class="w-full rounded-lg px-3 py-2 text-sm tracking-widest text-body bg-surface border field-border sm:max-w-[10rem]">
                                <button type="submit" formaction="{{ route('agreement.public.code', ['agreement' => $agreement->unique_hash]) }}" formnovalidate
                                    class="rounded-lg border border-line-default px-4 py-2 text-sm font-medium text-body hover:bg-hover">
                                    {{ session('code_sent') ? $t('agreements.public_code_resend') : $t('agreements.public_code_send') }}
                                </button>
                            </div>
                            @error('code')
                                <p class="mt-1 text-sm text-alert-error-text">{{ $t('errors.'.$message) }}</p>
                            @enderror
                        </div>
                    @endif

                    <div class="flex items-start gap-3">
                        <input id="consent" name="consent" type="checkbox" value="1" required class="mt-1">
                        <label for="consent" class="text-sm text-body">{{ $t('agreements.public_consent') }}</label>
                    </div>
                    @error('consent')
                        <p class="text-sm text-alert-error-text">{{ $t('agreements.public_consent_required') }}</p>
                    @enderror

                    <p class="text-xs text-muted">{{ $t('agreements.public_not_certified') }}</p>

                    <div class="flex flex-col-reverse gap-3 sm:flex-row">
                        <button type="submit" form="decline-form"
                            class="flex-1 rounded-lg border border-line-default px-4 py-2.5 text-sm font-medium text-body hover:bg-hover">
                            {{ $t('agreements.public_decline') }}
                        </button>
                        <button type="submit"
                            class="flex-1 rounded-lg bg-btn-primary px-4 py-2.5 text-sm font-medium text-white hover:bg-btn-primary-hover">
                            {{ $t('agreements.public_sign') }}
                        </button>
                    </div>
                </form>
            @endif

            <p class="mt-8 text-center text-sm">
                <a class="text-primary-600 hover:underline" href="{{ route('agreement.public.pdf', ['agreement' => $agreement->unique_hash]) }}">
                    {{ $t('agreements.public_download') }}
                </a>
            </p>
        </article>
    </main>
</body>

</html>
