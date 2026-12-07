<?php

namespace App\Adapters\WhatsApp;

use App\Domains\Sales\Contracts\EstimateEmailSender;
use App\Domains\Sales\Contracts\EstimatePdfDataProvider;
use App\Domains\Sales\Mail\SendEstimateMail;
use App\Domains\Sales\Models\Estimate;
use App\Platform\WhatsApp\WhatsAppDelivery;
use RuntimeException;

/**
 * Estimates over WhatsApp when possible, by email otherwise.
 */
class WhatsAppFirstEstimateSender implements EstimateEmailSender
{
    public function __construct(
        private readonly EstimateEmailSender $email,
        private readonly WhatsAppDelivery $whatsApp,
    ) {}

    public function send(array $data): void
    {
        if ($this->whatsApp->canReach(WhatsAppDelivery::customerOf($data)) && empty($data['attach']['data'])) {
            // WhatsApp always carries the PDF, whatever the email attachment setting says.
            $data['attach']['data'] = app(EstimatePdfDataProvider::class)->getPdfData(Estimate::findOrFail($data['estimate']['id']));
        }

        if ($this->whatsApp->deliver($data, fn (array $payload): string => (new SendEstimateMail($payload))->publicUrl())) {
            return;
        }

        if (! WhatsAppDelivery::hasEmail($data)) {
            throw new RuntimeException('WhatsApp delivery failed and there is no email address to fall back to.');
        }

        $this->email->send($data);
    }
}
