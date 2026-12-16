<?php

namespace App\Domains\Agreements\Application;

use App\Domains\Accounts\Models\CompanySetting;
use App\Domains\Agreements\Mail\SendAgreementMail;
use App\Domains\Agreements\Models\Agreement;
use App\Platform\Mail\Contracts\MailConfigurator;
use App\Platform\WhatsApp\WhatsAppDelivery;
use App\Support\Urls\CustomerUrl;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Sending an agreement to its customer: a message with the link to the
 * public page, then the draft becomes sent. It goes over WhatsApp when the
 * company has that on and the customer has a usable number, and by email
 * otherwise or when a request names an address. Nothing is sent for an
 * agreement that is not a draft, and a failed send leaves it a draft.
 */
class AgreementDelivery
{
    public function __construct(
        private readonly AgreementService $agreements,
        private readonly MailConfigurator $mailConfigurator,
        private readonly WhatsAppDelivery $whatsApp,
    ) {}

    /**
     * The address customers open to read and answer the agreement.
     */
    public static function publicUrl(Agreement $agreement): string
    {
        return CustomerUrl::route('agreement.public', ['agreement' => $agreement->unique_hash]);
    }

    /**
     * The same agreement as a PDF.
     */
    public static function pdfUrl(Agreement $agreement): string
    {
        return CustomerUrl::route('agreement.public.pdf', ['agreement' => $agreement->unique_hash]);
    }

    /**
     * @param  array{to?: ?string, subject?: ?string, body?: ?string}  $data
     *
     * @throws ValidationException when it is not a draft or the customer can be reached neither on WhatsApp nor by email
     */
    public function send(Agreement $agreement, array $data = []): Agreement
    {
        if ($agreement->status !== Agreement::STATUS_DRAFT) {
            throw ValidationException::withMessages(['id' => ['agreement_wrong_status']]);
        }

        $agreement->loadMissing(['customer', 'company']);

        $named = filled($data['to'] ?? null);
        $to = $named ? $data['to'] : $agreement->customer?->email;
        $customer = $agreement->customer?->toArray();
        $viaWhatsApp = ! $named && $this->whatsApp->canReach($customer);

        if (! $viaWhatsApp && blank($to)) {
            throw ValidationException::withMessages(['to' => [$customer === null || blank($agreement->customer?->phone)
                ? 'agreement_send_no_email'
                : 'agreement_send_no_whatsapp']]);
        }

        $language = CompanySetting::getSetting('language', $agreement->company_id) ?: config('app.locale');

        $previous = App::getLocale();
        App::setLocale($language);

        try {
            $company = $agreement->company;

            $payload = [
                'from' => (string) config('mail.from.address'),
                'to' => $to,
                'subject' => filled($data['subject'] ?? null)
                    ? $data['subject']
                    : __('agreement_mail_subject', ['number' => $agreement->agreement_number, 'company' => $company->name]),
                'body' => filled($data['body'] ?? null)
                    ? $data['body']
                    : __('agreement_mail_body', ['title' => $agreement->title, 'company' => $company->name]),
                'url' => self::publicUrl($agreement),
                'company_name' => $company->name,
                'logo' => $company->logo_path,
            ];

            $sent = $viaWhatsApp
                && $this->whatsApp->deliver([...$payload, 'customer' => $customer], fn (): string => self::publicUrl($agreement));

            if (! $sent) {
                if (blank($to)) {
                    throw ValidationException::withMessages(['to' => ['agreement_send_failed']]);
                }

                $this->mailConfigurator->applyCompanyConfig($agreement->company_id);

                Mail::to($to)->send(new SendAgreementMail($payload, $agreement->id));
            }
        } finally {
            App::setLocale($previous);
        }

        return $this->agreements->markSent($agreement);
    }

    /**
     * Tell the customer a signed agreement has been ended: on WhatsApp when it
     * can reach them, else by email. The agreement is already terminated, so a
     * notice that cannot go out is reported and never undoes it.
     *
     * @return string|null `whatsapp`, `email`, or null when the customer could not be reached
     */
    public function notifyTerminated(Agreement $agreement): ?string
    {
        $agreement->loadMissing(['customer', 'company']);

        $customer = $agreement->customer?->toArray();
        $to = $agreement->customer?->email;

        $language = CompanySetting::getSetting('language', $agreement->company_id) ?: config('app.locale');
        $previous = App::getLocale();
        App::setLocale($language);

        try {
            $company = $agreement->company;
            $replace = ['company' => $company->name, 'title' => $agreement->title, 'number' => $agreement->agreement_number];
            $body = __('agreement_terminated_message', $replace);
            $url = self::publicUrl($agreement);

            if ($this->whatsApp->sendText($customer, $body."\n\n".$url)) {
                return 'whatsapp';
            }

            if (blank($to)) {
                return null;
            }

            $this->mailConfigurator->applyCompanyConfig($agreement->company_id);

            Mail::to($to)->send(new SendAgreementMail([
                'from' => (string) config('mail.from.address'),
                'to' => $to,
                'subject' => __('agreement_terminated_subject', $replace),
                'body' => $body,
                'url' => $url,
                'company_name' => $company->name,
                'logo' => $company->logo_path,
            ], $agreement->id));

            return 'email';
        } catch (Throwable $error) {
            report($error);

            return null;
        } finally {
            App::setLocale($previous);
        }
    }
}
