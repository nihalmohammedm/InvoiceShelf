<?php

namespace App\Domains\Projects\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Incoming payload for the bulk removal of projects. Whether a project may go
 * is decided by the service, which refuses one that has invoices.
 */
class DeleteProjectsRequest extends FormRequest
{
    /**
     * Access is settled by the policy in the controller.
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
            'ids' => ['required', 'array'],
            'ids.*' => ['required', Rule::exists('projects', 'id')],
        ];
    }
}
