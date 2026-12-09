<?php

namespace App\Domains\Sales\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * What sending an invoice takes: only the message, which defaults to the
 * company's invoice message. The invoice goes to the customer's WhatsApp
 * number; an API client may still name an email address (`to`) with a sender,
 * subject and carbon copies, and it is then sent by email.
 */
class SendInvoiceRequest extends FormRequest
{
    /**
     * The send ability is checked in the controller.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'body' => 'nullable|string',
            'subject' => 'nullable|string',
            'from' => 'nullable|string',
            'to' => 'nullable|string',
            'cc' => 'nullable',
            'bcc' => 'nullable',
        ];
    }
}
