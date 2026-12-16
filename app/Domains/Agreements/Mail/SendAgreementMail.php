<?php

namespace App\Domains\Agreements\Mail;

use App\Domains\Agreements\Models\Agreement;
use App\Platform\Mail\Application\OutgoingSender;
use App\Platform\Mail\Models\EmailLog;
use App\Platform\Persistence\ModelIdentityMap;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

/**
 * The agreement as its customer receives it: a short message and a link to
 * the page where they read it and answer. The send is written to the email
 * log first, like every other document's.
 */
class SendAgreementMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    /**
     * @param  array<string, mixed>  $data  `from`, `to`, `subject`, `body`, `url`
     *                                      and the company's `company_name` and `logo`
     */
    public function __construct(public array $data, private readonly int $agreementId) {}

    public function build(): static
    {
        EmailLog::create([
            'from' => $this->data['from'],
            'to' => $this->data['to'],
            'subject' => $this->data['subject'],
            'body' => $this->data['body'],
            'mailable_type' => ModelIdentityMap::aliasFor(Agreement::class),
            'mailable_id' => $this->agreementId,
        ]);

        return OutgoingSender::apply($this, $this->data['from'], config('mail.from.name'))
            ->subject($this->data['subject'])
            ->markdown('emails.send.agreement');
    }
}
