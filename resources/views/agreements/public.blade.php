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
    <style>
        .signature-pad { width: 100%; aspect-ratio: 3 / 1; touch-action: none; cursor: crosshair; background: #fff; border: 1px solid var(--color-line-strong); border-radius: 0.5rem; }

        /* Full screen: the pad as large as the screen allows, beside nothing but its buttons. */
        #signature-dialog { width: 100vw; height: 100vh; height: 100dvh; max-width: none; max-height: none; margin: 0; padding: 0; border: 0; overflow: hidden; background: var(--color-surface); overscroll-behavior: contain; }
        #signature-stage { --w: 100vw; --h: 100vh; box-sizing: border-box; display: flex; flex-direction: column; gap: 10px; width: var(--w); height: var(--h); padding: 12px; }
        #signature-stage .signature-holder { flex: 1; min-height: 0; display: flex; align-items: center; justify-content: center; }
        #signature-stage .signature-pad { width: min(100%, calc((var(--h) - 80px) * 3)); }
        #signature-open { display: none; }
        @supports (height: 100dvh) { #signature-stage { --w: 100dvw; --h: 100dvh; } }
        @media (pointer: coarse), (max-width: 640px) { #signature-open { display: inline-block; } }
        /* A phone held upright gets the pad on its side, for browsers that cannot turn the screen themselves. Keep the query in step with the script. */
        @media (orientation: portrait) and (max-width: 640px) {
            #signature-stage { --w: 100vh; --h: 100vw; position: absolute; top: 0; left: 100vw; transform-origin: top left; transform: rotate(90deg); }
            @supports (height: 100dvh) { #signature-stage { --w: 100dvh; --h: 100dvw; left: 100dvw; } }
        }
    </style>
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
                    {{ $t('agreements.public_signed', ['name' => $agreement->signed_name, 'date' => \App\Domains\Agreements\Application\SignatureStamp::signedAt($agreement)]) }}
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

                    <div>
                        <label class="mb-1 block text-sm font-medium text-heading">{{ $t('agreements.public_signature') }}</label>
                        <p class="mb-2 text-xs text-muted">{{ $t('agreements.public_signature_hint') }}</p>
                        <div id="signature-inline">
                            <canvas id="signature-pad" width="720" height="240" class="signature-pad" aria-label="{{ $t('agreements.public_signature') }}"></canvas>
                        </div>
                        <input type="hidden" name="signature" id="signature" value="">
                        <div class="mt-1 flex items-center justify-between gap-3">
                            <div class="flex items-center gap-3">
                                <button type="button" id="signature-open" class="rounded-lg border border-line-default px-4 py-2 text-sm font-medium text-body hover:bg-hover">{{ $t('agreements.public_signature_fullscreen') }}</button>
                                <button type="button" data-signature-clear class="py-2 text-sm text-primary-600 hover:underline">{{ $t('agreements.public_signature_clear') }}</button>
                            </div>
                            @error('signature')
                                <p class="text-sm text-alert-error-text">{{ $t('agreements.public_signature_required') }}</p>
                            @enderror
                        </div>
                    </div>

                    <div>
                        <label for="code" class="mb-1 block text-sm font-medium text-heading">{{ $t('agreements.public_code') }}</label>
                        @if ($codeChannel)
                            <p class="mb-2 text-xs text-muted">{{ $t($codeChannel === 'whatsapp' ? 'agreements.public_code_hint_whatsapp' : 'agreements.public_code_hint_email', ['to' => $codeTo]) }}</p>
                            @if (session('code_sent'))
                                <p class="mb-2 text-sm text-alert-success-text">{{ $t('agreements.public_code_sent', ['to' => $codeTo]) }}</p>
                            @endif
                        @else
                            <p class="mb-2 text-sm text-alert-warning-text">{{ $t('agreements.public_code_unreachable') }}</p>
                        @endif
                        <div class="flex flex-col gap-2 sm:flex-row">
                            <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]*"
                                class="w-full rounded-lg px-3 py-2 text-sm tracking-widest text-body bg-surface border field-border sm:max-w-[10rem]">
                            @if ($codeChannel)
                                <button type="submit" id="code-send" formaction="{{ route('agreement.public.code', ['agreement' => $agreement->unique_hash]) }}" formnovalidate
                                    class="rounded-lg border border-line-default px-4 py-2 text-sm font-medium text-body hover:bg-hover">
                                    {{ session('code_sent') ? $t('agreements.public_code_resend') : $t('agreements.public_code_send') }}
                                </button>
                            @endif
                        </div>
                        <p id="code-status" class="mt-1 hidden text-sm"></p>
                        @error('code')
                            <p class="mt-1 text-sm text-alert-error-text">{{ $t('errors.'.$message) }}</p>
                        @enderror
                    </div>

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

    @if ($answerable)
        <dialog id="signature-dialog" aria-label="{{ $t('agreements.public_signature') }}">
            <div id="signature-stage">
                <div class="flex items-center justify-between gap-3">
                    <p class="text-sm text-muted">{{ $t('agreements.public_signature_turn') }}</p>
                    <div class="flex shrink-0 items-center gap-3">
                        <button type="button" data-signature-clear class="rounded-lg border border-line-default px-4 py-2 text-sm font-medium text-body hover:bg-hover">{{ $t('agreements.public_signature_clear') }}</button>
                        <button type="button" id="signature-done" class="rounded-lg bg-btn-primary px-4 py-2 text-sm font-medium text-white hover:bg-btn-primary-hover">{{ $t('agreements.public_signature_done') }}</button>
                    </div>
                </div>
                <div class="signature-holder"></div>
            </div>
        </dialog>
        @php
            $codeMessages = [
                'sent' => $codeTo ? $t('agreements.public_code_sent', ['to' => $codeTo]) : '',
                'resend' => $t('agreements.public_code_resend'),
                'failed' => $t('errors.signing_code_failed'),
                'errors' => collect(['signing_code_wait', 'signing_code_too_many', 'signing_code_failed', 'signing_code_no_channel', 'agreement_wrong_status', 'agreement_expired'])
                    ->mapWithKeys(fn ($key) => [$key => $t('errors.'.$key)])
                    ->all(),
            ];
        @endphp
        <script>
            (function () {
                var canvas = document.getElementById('signature-pad');
                if (!canvas) return;

                var ctx = canvas.getContext('2d');
                var input = document.getElementById('signature');
                var form = canvas.closest('form');
                var drawing = false, dirty = false, last = null;
                var dialog = document.getElementById('signature-dialog');
                var sideways = window.matchMedia('(orientation: portrait) and (max-width: 640px)');

                // A white sheet with black ink, so the signature reads the same on any theme and on the PDF.
                function reset() {
                    ctx.fillStyle = '#fff';
                    ctx.fillRect(0, 0, canvas.width, canvas.height);
                    ctx.strokeStyle = '#111';
                    ctx.lineWidth = 4;
                    ctx.lineCap = 'round';
                    ctx.lineJoin = 'round';
                    dirty = false;
                    input.value = '';
                }

                function point(event) {
                    var rect = canvas.getBoundingClientRect();

                    // On its side the pad's width runs down the screen and its height runs right to left.
                    if (dialog.open && sideways.matches) {
                        return {
                            x: (event.clientY - rect.top) * canvas.width / rect.height,
                            y: (rect.right - event.clientX) * canvas.height / rect.width
                        };
                    }

                    return {
                        x: (event.clientX - rect.left) * canvas.width / rect.width,
                        y: (event.clientY - rect.top) * canvas.height / rect.height
                    };
                }

                function save() {
                    input.value = dirty ? canvas.toDataURL('image/png') : '';
                }

                canvas.addEventListener('pointerdown', function (event) {
                    event.preventDefault();
                    canvas.setPointerCapture(event.pointerId);
                    drawing = true;
                    dirty = true;
                    last = point(event);
                    ctx.beginPath();
                    ctx.arc(last.x, last.y, 2, 0, Math.PI * 2);
                    ctx.fillStyle = '#111';
                    ctx.fill();
                });

                canvas.addEventListener('pointermove', function (event) {
                    if (!drawing) return;
                    event.preventDefault();
                    var next = point(event);
                    ctx.beginPath();
                    ctx.moveTo(last.x, last.y);
                    ctx.lineTo(next.x, next.y);
                    ctx.stroke();
                    last = next;
                });

                ['pointerup', 'pointercancel'].forEach(function (name) {
                    canvas.addEventListener(name, function () {
                        drawing = false;
                        save();
                    });
                });

                document.querySelectorAll('[data-signature-clear]').forEach(function (button) {
                    button.addEventListener('click', reset);
                });

                // The one canvas moves between the page and the full screen, so the drawing goes with it.
                var opener = document.getElementById('signature-open');
                var root = document.documentElement;

                function showDialog() {
                    if (dialog.open) return;
                    dialog.querySelector('.signature-holder').appendChild(canvas);
                    dialog.showModal();
                }

                if (dialog.showModal) {
                    opener.addEventListener('click', function () {
                        // Android can hide the browser and turn the screen itself. Where that is not
                        // possible (iPhone), the dialog fills the page and the styles turn the pad.
                        if (!root.requestFullscreen) {
                            showDialog();
                            return;
                        }

                        Promise.resolve(root.requestFullscreen()).then(function () {
                            return screen.orientation && screen.orientation.lock ? screen.orientation.lock('landscape') : null;
                        }).catch(function () {}).then(showDialog);
                    });

                    document.getElementById('signature-done').addEventListener('click', function () { dialog.close(); });

                    dialog.addEventListener('close', function () {
                        drawing = false;
                        save();
                        document.getElementById('signature-inline').appendChild(canvas);
                        if (screen.orientation && screen.orientation.unlock) {
                            try { screen.orientation.unlock(); } catch (error) { /* nothing was locked */ }
                        }
                        if (document.fullscreenElement) document.exitFullscreen().catch(function () {});
                    });

                    // The phone's back gesture leaves full screen; the pad closes with it.
                    document.addEventListener('fullscreenchange', function () {
                        if (!document.fullscreenElement && dialog.open) dialog.close();
                    });
                } else {
                    opener.remove();
                }

                form.addEventListener('submit', save);
                reset();

                // Asking for a code in the background keeps the drawing on the page; without
                // script the button posts the form and the page reloads as before.
                var send = document.getElementById('code-send');
                var status = document.getElementById('code-status');
                var messages = @json($codeMessages);

                if (send) {
                    send.addEventListener('click', function (event) {
                        event.preventDefault();
                        send.disabled = true;
                        var token = form.querySelector('input[name=_token]').value;

                        fetch(send.getAttribute('formaction'), {
                            method: 'POST',
                            headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' },
                            credentials: 'same-origin'
                        }).then(function (response) {
                            return response.json().catch(function () { return {}; }).then(function (body) {
                                return { ok: response.ok, body: body };
                            });
                        }).then(function (result) {
                            status.classList.remove('hidden', 'text-alert-success-text', 'text-alert-error-text');
                            if (result.ok) {
                                status.textContent = messages.sent;
                                status.classList.add('text-alert-success-text');
                                send.textContent = messages.resend;
                                setTimeout(function () { send.disabled = false; }, 60000);
                            } else {
                                status.textContent = messages.errors[result.body.error] || messages.failed;
                                status.classList.add('text-alert-error-text');
                                send.disabled = false;
                            }
                        }).catch(function () {
                            status.classList.remove('hidden');
                            status.classList.add('text-alert-error-text');
                            status.textContent = messages.failed;
                            send.disabled = false;
                        });
                    });
                }
            })();
        </script>
    @endif
</body>

</html>
