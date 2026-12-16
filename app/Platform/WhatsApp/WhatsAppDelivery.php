<?php

namespace App\Platform\WhatsApp;

use App\Domains\Accounts\Models\CompanySetting;
use Throwable;

/**
 * Sends a document message (invoice, estimate, receipt, reminder) over
 * WhatsApp instead of email (payment reminders never fall back to email), when the company has turned that on and the
 * customer has a phone number.
 *
 * It takes the same payload the mail senders get, so the message is the
 * email's body as plain text, the payment link when there is one, and the
 * PDF as a document when the email would have carried it. It never throws:
 * `deliver` returns false for "not applicable" and for "failed", and the
 * caller falls back to email either way.
 */
class WhatsAppDelivery
{
    public const ENABLED_SETTING = 'whatsapp_enabled';

    public const COUNTRY_CODE_SETTING = 'whatsapp_default_country_code';

    public function __construct(private readonly GowaClient $client) {}

    /**
     * Whether WhatsApp would be used for this customer: GOWA is configured,
     * the company turned it on, and the customer's phone is a usable number.
     *
     * @param  array<string, mixed>|null  $customer
     */
    public function canReach(?array $customer): bool
    {
        return $this->phoneFor($customer) !== null;
    }

    /**
     * A plain text message to the customer, such as a one-time code. Unlike
     * `deliver` it has no email to fall back to, so it says whether it went.
     *
     * @param  array<string, mixed>|null  $customer
     */
    public function sendText(?array $customer, string $text): bool
    {
        $phone = $this->phoneFor($customer);

        if ($phone === null) {
            return false;
        }

        try {
            $this->client->sendText($phone, $text);
        } catch (Throwable $error) {
            report($error);

            return false;
        }

        return true;
    }

    /**
     * The number a message to this customer would go to, as digits with the
     * country code, or null when WhatsApp cannot reach them.
     *
     * @param  array<string, mixed>|null  $customer
     */
    public function numberFor(?array $customer): ?string
    {
        return $this->phoneFor($customer);
    }

    /**
     * @param  array<string, mixed>  $data  the mail payload
     * @param  callable(array<string, mixed>): string  $publicUrl  makes the document's public link from a mail
     *                                                             payload, logging the recipient it holds
     * @return bool true when the message was sent over WhatsApp
     */
    public function deliver(array $data, callable $publicUrl): bool
    {
        $phone = $this->phoneFor(self::customerOf($data));

        if ($phone === null) {
            return false;
        }

        try {
            // The link is logged against the phone number, not an email address.
            $data['url'] = $publicUrl([...$data, 'to' => 'whatsapp:'.$phone, 'cc' => null, 'bcc' => null]);
            $text = $this->text($data);
            $pdf = $data['attach']['data'] ?? null;

            if ($pdf) {
                $this->client->sendFile($phone, $text, $pdf->output(), (string) ($data['attach']['filename'] ?? 'document.pdf'));
            } else {
                $this->client->sendText($phone, $text);
            }
        } catch (Throwable $error) {
            report($error);

            return false;
        }

        return true;
    }

    /**
     * The customer in a mail payload. Invoices carry it as `customer`;
     * estimates and payment receipts as `user`.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>|null
     */
    public static function customerOf(array $data): ?array
    {
        $customer = $data['customer'] ?? $data['user'] ?? null;

        return is_array($customer) ? $customer : null;
    }

    /**
     * Whether the payload has an email address to fall back to. A
     * `whatsapp:` recipient is a log label, not an address.
     *
     * @param  array<string, mixed>  $data
     */
    public static function hasEmail(array $data): bool
    {
        return filled($data['to'] ?? null) && ! str_starts_with((string) $data['to'], 'whatsapp:');
    }

    /**
     * The customer's number as digits with the country code, or null when
     * WhatsApp is off, GOWA is not configured, or the phone is unusable.
     *
     * @param  array<string, mixed>|null  $customer
     */
    private function phoneFor(?array $customer): ?string
    {
        $companyId = $customer['company_id'] ?? null;

        if ($customer === null || $companyId === null || ! $this->client->configured()) {
            return null;
        }

        if (CompanySetting::getSetting(self::ENABLED_SETTING, $companyId) !== 'YES') {
            return null;
        }

        return self::normalize(
            (string) ($customer['phone'] ?? ''),
            (string) CompanySetting::getSetting(self::COUNTRY_CODE_SETTING, $companyId),
        );
    }

    /**
     * Digits with country code. A number written with + or 00 is taken as
     * complete; a local number (10 digits or fewer, a leading 0 dropped) gets
     * the company's default country code. Anything that is not 8 to 15
     * digits is not a number WhatsApp can use.
     */
    public static function normalize(string $phone, string $defaultCountryCode): ?string
    {
        $phone = trim($phone);
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        $countryCode = preg_replace('/\D+/', '', $defaultCountryCode) ?? '';

        if ($digits === '') {
            return null;
        }

        if (str_starts_with($phone, '+')) {
            // already international
        } elseif (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        } else {
            $local = ltrim($digits, '0');

            if ($countryCode !== '' && strlen($local) <= 10) {
                $digits = $countryCode.$local;
            }
        }

        return preg_match('/^\d{8,15}$/', $digits) === 1 ? $digits : null;
    }

    /**
     * The email body as WhatsApp text, then the payment link.
     *
     * @param  array<string, mixed>  $data
     */
    private function text(array $data): string
    {
        $html = (string) (($data['body'] ?? '') !== '' ? $data['body'] : ($data['subject'] ?? ''));

        $html = preg_replace('#<\s*br\s*/?>#i', "\n", $html) ?? $html;
        $html = preg_replace('#</\s*(p|div|li|h[1-6]|tr)\s*>#i', "\n", $html) ?? $html;
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim(preg_replace("/[ \t]+\n/", "\n", preg_replace("/\n{3,}/", "\n\n", $text) ?? $text) ?? $text);

        if (! empty($data['url'])) {
            $text .= "\n\n".$data['url'];
        }

        return $text;
    }
}
