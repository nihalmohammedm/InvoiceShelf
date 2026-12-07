<?php

namespace App\Domains\Sales\Mail;

use App\Domains\Sales\Models\Invoice;
use App\Platform\Mail\Application\OutgoingSender;
use App\Platform\Mail\Models\EmailLog;
use App\Platform\Persistence\ModelIdentityMap;
use App\Support\PublicToken;
use App\Support\Urls\CustomerUrl;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * Mailable for sending a credit note (Stornorechnung) to a customer.
 *
 * A credit note is persisted as an Invoice row (type = CREDIT_NOTE), so the
 * mailable and its EmailLog reference the Invoice model. PR #536 imported a
 * non-existent CreditNote model here (issue #4); this uses the correct import.
 */
class SendCreditNoteMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public $data = [];

    public function __construct($data)
    {
        $this->data = $data;
    }

    /**
     * The public link to this credit note, logged like an email would be.
     */
    public function publicUrl(): string
    {
        return CustomerUrl::route('invoice', ['email_log' => $this->logDelivery()]);
    }

    public function build()
    {
        $this->data['url'] = $this->publicUrl();

        $mailContent = OutgoingSender::apply($this, $this->data['from'], config('mail.from.name'))
            ->subject($this->data['subject'])
            ->markdown('emails.send.credit-note', ['data' => $this->data]);

        if ($this->data['attach']['data']) {
            $mailContent->attachData(
                $this->data['attach']['data']->output(),
                $this->data['attach']['filename'] ?? $this->data['invoice']['invoice_number'].'.pdf'
            );
        }

        return $mailContent;
    }

    private function logDelivery(): string
    {
        $log = EmailLog::create([
            'from' => $this->data['from'],
            'to' => $this->data['to'],
            'cc' => $this->data['cc'] ?? null,
            'bcc' => $this->data['bcc'] ?? null,
            'subject' => $this->data['subject'],
            'body' => $this->data['body'],
            'mailable_type' => ModelIdentityMap::aliasFor(Invoice::class),
            'mailable_id' => $this->data['invoice']['id'],
        ]);

        $log->token = PublicToken::make();
        $log->save();

        return $log->token;
    }
}
