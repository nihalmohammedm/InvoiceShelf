<?php

namespace App\Domains\Agreements\Application;

use App\Domains\Accounts\Models\CompanySetting;
use App\Domains\Agreements\Models\Agreement;
use App\Platform\WhatsApp\WhatsAppDelivery;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * The one-time code a customer enters to sign an agreement. The link in the
 * message is a secret anyone holding it could use, so when the customer can
 * be reached on WhatsApp the signature also needs a code sent to their phone.
 *
 * Only a keyed hash of the code is kept, for ten minutes; five wrong guesses
 * burn it, and a new one cannot be asked for within a minute or more than five
 * times an hour. A customer WhatsApp cannot reach has no code to receive, so
 * they sign as before.
 */
class AgreementSigningCode
{
    public const LIFETIME_MINUTES = 10;

    private const MAX_ATTEMPTS = 5;

    private const RESEND_SECONDS = 60;

    private const SENDS_PER_HOUR = 5;

    public function __construct(private readonly WhatsAppDelivery $whatsApp) {}

    /**
     * Whether signing this agreement needs a code.
     */
    public function required(Agreement $agreement): bool
    {
        return $this->number($agreement) !== null;
    }

    /**
     * The phone as shown to the signer, all but the last four digits hidden.
     */
    public function maskedNumber(Agreement $agreement): ?string
    {
        $number = $this->number($agreement);

        return $number === null ? null : '+'.str_repeat('•', max(0, strlen($number) - 4)).substr($number, -4);
    }

    /**
     * Send a fresh code, replacing any earlier one.
     *
     * @throws ValidationException
     */
    public function send(Agreement $agreement): void
    {
        if (! $this->required($agreement)) {
            throw ValidationException::withMessages(['id' => ['signing_code_not_needed']]);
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
            $sent = $this->whatsApp->sendText($agreement->customer?->toArray(), __('agreement_signing_code_message', [
                'code' => $code,
                'company' => $agreement->company->name,
                'minutes' => self::LIFETIME_MINUTES,
            ]));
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
