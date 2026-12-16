<?php

namespace App\Domains\Agreements\Mail;

use App\Platform\Mail\Application\OutgoingSender;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * The one-time code for signing an agreement, for a customer who cannot be
 * reached on WhatsApp. Unlike the agreement's own email it is not written to
 * the email log, because the log would keep a live code in plain text.
 */
class SendSigningCodeMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    /**
     * @param  array<string, mixed>  $data  `from`, `subject`, `body`, `code` and the company's `company_name` and `logo`
     */
    public function __construct(public array $data) {}

    public function build(): static
    {
        return OutgoingSender::apply($this, $this->data['from'], config('mail.from.name'))
            ->subject($this->data['subject'])
            ->markdown('emails.send.agreement-code');
    }
}
