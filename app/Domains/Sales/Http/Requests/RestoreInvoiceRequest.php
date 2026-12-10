<?php

namespace App\Domains\Sales\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Payload of the bulk invoice restore endpoint: a list of ids of deleted
 * invoices. Company scoping is applied by the controller when it resolves the
 * ids; ids that are not deleted invoices of the company are skipped.
 */
class RestoreInvoiceRequest extends FormRequest
{
    /**
     * The ability is checked in the controller.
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
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['required', 'integer'],
        ];
    }
}
