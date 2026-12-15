<?php

namespace App\Domains\Projects\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Incoming payload for the bulk removal of time entries. Whether one may go is
 * decided by the service, which refuses an entry that has been billed.
 */
class DeleteTimeEntriesRequest extends FormRequest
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
            'ids.*' => ['required', Rule::exists('time_entries', 'id')],
        ];
    }
}
