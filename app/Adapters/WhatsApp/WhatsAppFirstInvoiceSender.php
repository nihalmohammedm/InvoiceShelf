<?php

namespace App\Adapters\WhatsApp;

use App\Domains\Sales\Contracts\InvoiceEmailSender;
use App\Domains\Sales\Contracts\InvoicePdfDataProvider;
use App\Domains\Sales\Mail\SendCreditNoteMail;
use App\Domains\Sales\Mail\SendInvoiceMail;
use App\Domains\Sales\Models\Invoice;
use App\Platform\WhatsApp\WhatsAppDelivery;
use RuntimeException;

/**
 * Sends invoices (and credit notes) and payment reminders over WhatsApp when
 * the company turned that on and the customer has a phone number; otherwise,
 * or when WhatsApp fails, by email as before.
 */
class WhatsAppFirstInvoiceSender implements InvoiceEmailSender
{
    public function __construct(
        private readonly InvoiceEmailSender $email,
        private readonly WhatsAppDelivery $whatsApp,
    ) {}

    public function send(array $data, bool $creditNote): void
    {
        if ($this->whatsApp->canReach(WhatsAppDelivery::customerOf($data)) && empty($data['attach']['data'])) {
            // WhatsApp always carries the PDF, whatever the email attachment setting says.
            $data['attach']['data'] = app(InvoicePdfDataProvider::class)->getPdfData(Invoice::findOrFail($data['invoice']['id']));
        }

        $mailable = $creditNote ? SendCreditNoteMail::class : SendInvoiceMail::class;

        if ($this->whatsApp->deliver($data, fn (array $payload): string => (new $mailable($payload))->publicUrl())) {
            return;
        }

        if (! WhatsAppDelivery::hasEmail($data)) {
            throw new RuntimeException('WhatsApp delivery failed and there is no email address to fall back to.');
        }

        $this->email->send($data, $creditNote);
    }
}
