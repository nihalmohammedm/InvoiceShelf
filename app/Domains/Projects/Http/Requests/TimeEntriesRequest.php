<?php

namespace App\Domains\Projects\Http\Requests;

use App\Domains\Projects\Models\TimeEntry;
use App\Rules\BelongsToCompany;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Incoming payload for logging or editing a time entry. The company and the
 * person who worked are stamped from the request context.
 */
class TimeEntriesRequest extends FormRequest
{
    /**
     * Access is settled by the time entry policy in the controller.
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
            'project_id' => ['required', new BelongsToCompany('projects', $this->header('company'))],
            'entry_date' => ['required', 'date'],
            'minutes' => ['required', 'integer', 'min:1', 'max:'.TimeEntry::MAX_MINUTES],
            'note' => ['nullable', 'string', 'max:65000'],
            'billable' => ['sometimes', 'boolean'],
            'hourly_rate' => ['nullable', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getTimeEntryPayload(): array
    {
        return $this->safe()->only(['project_id', 'entry_date', 'minutes', 'note', 'billable', 'hourly_rate']);
    }
}
