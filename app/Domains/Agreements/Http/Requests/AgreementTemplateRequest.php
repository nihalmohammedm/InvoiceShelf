<?php

namespace App\Domains\Agreements\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Incoming payload for writing an agreement template.
 */
class AgreementTemplateRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:500000'],
        ];
    }
}
