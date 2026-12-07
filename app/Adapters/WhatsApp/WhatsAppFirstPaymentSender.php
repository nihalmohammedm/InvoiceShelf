<?php

namespace App\Adapters\WhatsApp;

use App\Domains\Receivables\Contracts\PaymentEmailSender;
use App\Domains\Receivables\Contracts\PaymentPdfDataProvider;
use App\Domains\Receivables\Mail\SendPaymentMail;
use App\Domains\Receivables\Models\Payment;
use App\Platform\WhatsApp\WhatsAppDelivery;
use RuntimeException;

/**
 * Payment receipts over WhatsApp when possible, by email otherwise.
 */
class WhatsAppFirstPaymentSender implements PaymentEmailSender
{
    public function __construct(
        private readonly PaymentEmailSender $email,
        private readonly WhatsAppDelivery $whatsApp,
    ) {}

    public function send(array $data): void
    {
        if ($this->whatsApp->canReach(WhatsAppDelivery::customerOf($data)) && empty($data['attach']['data'])) {
            // WhatsApp always carries the PDF, whatever the email attachment setting says.
            $data['attach']['data'] = app(PaymentPdfDataProvider::class)->getPdfData(Payment::findOrFail($data['payment']['id']));
        }

        if ($this->whatsApp->deliver($data, fn (array $payload): string => (new SendPaymentMail($payload))->publicUrl())) {
            return;
        }

        if (! WhatsAppDelivery::hasEmail($data)) {
            throw new RuntimeException('WhatsApp delivery failed and there is no email address to fall back to.');
        }

        $this->email->send($data);
    }
}
