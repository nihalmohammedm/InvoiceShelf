<?php

namespace App\Domains\Agreements\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Incoming payload for the bulk removal of agreements. Which ones may go is
 * decided by the service, which refuses any that has left draft.
 */
class DeleteAgreementsRequest extends FormRequest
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
            'ids' => ['required', 'array'],
            'ids.*' => ['required', Rule::exists('agreements', 'id')],
        ];
    }
}
