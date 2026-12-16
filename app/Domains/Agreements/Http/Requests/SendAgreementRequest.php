<?php

namespace App\Domains\Agreements\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * What a person may change when sending an agreement. All of it is optional:
 * left out, the customer's own address and the standard message are used.
 */
class SendAgreementRequest extends FormRequest
{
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
            'to' => ['nullable', 'email'],
            'subject' => ['nullable', 'string', 'max:255'],
            'body' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
