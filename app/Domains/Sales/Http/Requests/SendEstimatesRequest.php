<?php

namespace App\Domains\Sales\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The estimate message. Every field is optional; see EstimateService::sendFromDialog.
 */
class SendEstimatesRequest extends FormRequest
{
    /**
     * The send ability is checked in the controller.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Everything is optional: the estimate goes to the customer on WhatsApp,
     * and the service fills in the message when none is given.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'subject' => 'nullable',
            'body' => 'nullable',
            'from' => 'nullable',
            'to' => ['nullable', 'email'],
            'cc' => 'nullable',
            'bcc' => 'nullable',
        ];
    }
}
