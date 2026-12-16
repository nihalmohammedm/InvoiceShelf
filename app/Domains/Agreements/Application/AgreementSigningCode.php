<?php

namespace App\Domains\Agreements\Application;

use App\Domains\Accounts\Models\CompanySetting;
use App\Domains\Agreements\Mail\SendSigningCodeMail;
use App\Domains\Agreements\Models\Agreement;
use App\Platform\Mail\Contracts\MailConfigurator;
use App\Platform\WhatsApp\WhatsAppDelivery;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The one-time code a customer enters to sign an agreement. The link in the
 * message is a secret anyone holding it could use, so a signature also needs a
 * code sent to the customer.
 *
 * Only a keyed hash of the code is kept, for ten minutes; five wrong guesses
 * burn it, and a new one cannot be asked for within a minute or more than five
 * times an hour. It goes to the customer's WhatsApp, or to their email address
 * when WhatsApp cannot reach them, so every signature is confirmed.
 */
class AgreementSigningCode
{
    public const LIFETIME_MINUTES = 10;

    public const WHATSAPP = 'whatsapp';

    public const EMAIL = 'email';

    private const MAX_ATTEMPTS = 5;

    private const RESEND_SECONDS = 60;

    private const SENDS_PER_HOUR = 5;

    public function __construct(
        private readonly WhatsAppDelivery $whatsApp,
        private readonly MailConfigurator $mailConfigurator,
    ) {}

    /**
     * Where the code would go: WhatsApp when the customer can be reached
     * there, else their email address, else nowhere.
     */
    public function channel(Agreement $agreement): ?string
    {
        if ($this->number($agreement) !== null) {
            return self::WHATSAPP;
        }

        return filled($agreement->loadMissing('customer')->customer?->email) ? self::EMAIL : null;
    }

    /**
     * The phone or address as shown to the signer, most of it hidden.
     */
    public function maskedDestination(Agreement $agreement): ?string
    {
        $number = $this->number($agreement);

        if ($number !== null) {
            return '+'.str_repeat('•', max(0, strlen($number) - 4)).substr($number, -4);
        }

        $email = (string) $agreement->customer?->email;

        if ($email === '' || ! str_contains($email, '@')) {
            return null;
        }

        [$name, $domain] = explode('@', $email, 2);

        return mb_substr($name, 0, 1).str_repeat('•', max(2, mb_strlen($name) - 1)).'@'.$domain;
    }

    /**
     * Send a fresh code, replacing any earlier one.
     *
     * @throws ValidationException
     */
    public function send(Agreement $agreement): void
    {
        $channel = $this->channel($agreement);

        if ($channel === null) {
            throw ValidationException::withMessages(['id' => ['signing_code_no_channel']]);
        }

        if (! Cache::add($this->key('wait', $agreement), true, self::RESEND_SECONDS)) {
            throw ValidationException::withMessages(['id' => ['signing_code_wait']]);
        }

        $limit = $this->key('sends', $agreement);

        if (RateLimiter::tooManyAttempts($limit, self::SENDS_PER_HOUR)) {
            Cache::forget($this->key('wait', $agreement));

            throw ValidationException::withMessages(['id' => ['signing_code_too_many']]);
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $language = CompanySetting::getSetting('language', $agreement->company_id) ?: config('app.locale');
        $previous = App::getLocale();
        App::setLocale($language);

        try {
            $sent = $channel === self::WHATSAPP
                ? $this->sendWhatsApp($agreement, $code)
                : $this->sendEmail($agreement, $code);
        } finally {
            App::setLocale($previous);
        }

        if (! $sent) {
            Cache::forget($this->key('wait', $agreement));

            throw ValidationException::withMessages(['id' => ['signing_code_failed']]);
        }

        RateLimiter::hit($limit, 3600);

        Cache::put($this->key('code', $agreement), ['hash' => $this->hash($agreement, $code), 'attempts' => 0], now()->addMinutes(self::LIFETIME_MINUTES));
    }

    private function sendWhatsApp(Agreement $agreement, string $code): bool
    {
        return $this->whatsApp->sendText($agreement->customer?->toArray(), __('agreement_signing_code_message', $this->replacements($agreement, $code)));
    }

    private function sendEmail(Agreement $agreement, string $code): bool
    {
        try {
            $this->mailConfigurator->applyCompanyConfig($agreement->company_id);

            $replace = $this->replacements($agreement, $code);

            Mail::to($agreement->customer->email)->send(new SendSigningCodeMail([
                'from' => (string) config('mail.from.address'),
                'subject' => __('agreement_signing_code_subject', $replace),
                'body' => __('agreement_signing_code_message', $replace),
                'code' => $code,
                'company_name' => $agreement->company->name,
                'logo' => $agreement->company->logo_path,
            ]));
        } catch (Throwable $error) {
            report($error);

            return false;
        }

        return true;
    }

    /**
     * @return array<string, string|int>
     */
    private function replacements(Agreement $agreement, string $code): array
    {
        return ['code' => $code, 'company' => $agreement->company->name, 'minutes' => self::LIFETIME_MINUTES];
    }

    /**
     * Check the code the signer typed. A right code is used up; a wrong one
     * counts against the five allowed.
     *
     * @throws ValidationException
     */
    public function verify(Agreement $agreement, string $code): void
    {
        $key = $this->key('code', $agreement);
        $stored = Cache::get($key);

        if (! is_array($stored)) {
            throw ValidationException::withMessages(['code' => ['signing_code_expired']]);
        }

        if (hash_equals($stored['hash'], $this->hash($agreement, trim($code)))) {
            Cache::forget($key);

            return;
        }

        $stored['attempts']++;

        if ($stored['attempts'] >= self::MAX_ATTEMPTS) {
            Cache::forget($key);

            throw ValidationException::withMessages(['code' => ['signing_code_expired']]);
        }

        Cache::put($key, $stored, now()->addMinutes(self::LIFETIME_MINUTES));

        throw ValidationException::withMessages(['code' => ['signing_code_invalid']]);
    }

    private function number(Agreement $agreement): ?string
    {
        $agreement->loadMissing('customer');

        return $this->whatsApp->numberFor($agreement->customer?->toArray());
    }

    private function hash(Agreement $agreement, string $code): string
    {
        return hash_hmac('sha256', $agreement->id.':'.$code, (string) config('app.key'));
    }

    private function key(string $part, Agreement $agreement): string
    {
        return "agreement-signing-code:{$part}:{$agreement->id}";
    }
}
