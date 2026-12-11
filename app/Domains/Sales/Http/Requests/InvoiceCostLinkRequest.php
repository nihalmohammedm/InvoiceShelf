<?php

namespace App\Domains\Sales\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Payload of the call that attaches an existing expense or bill to an invoice.
 * The cost is looked up inside the active company by the controller.
 */
class InvoiceCostLinkRequest extends FormRequest
{
    /**
     * The abilities are checked in the controller.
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
            'type' => ['required', Rule::in(['expense', 'bill'])],
            'id' => ['required', 'integer'],
        ];
    }
}
