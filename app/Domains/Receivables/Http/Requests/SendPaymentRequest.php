<?php

namespace App\Domains\Receivables\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The receipt message. Every field is optional; see PaymentService::sendFromDialog.
 */
class SendPaymentRequest extends FormRequest
{
    /**
     * The send ability is checked by the controller, against the payment.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Everything is optional: the receipt goes to the customer on WhatsApp,
     * and the service fills in the message when none is given.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'subject' => ['nullable'],
            'body' => ['nullable'],
            'from' => ['nullable'],
            'to' => ['nullable', 'email'],
            'cc' => ['nullable'],
            'bcc' => ['nullable'],
        ];
    }
}
