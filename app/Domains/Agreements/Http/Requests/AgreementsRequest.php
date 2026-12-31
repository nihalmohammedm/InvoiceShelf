<?php

namespace App\Domains\Agreements\Http\Requests;

use App\Domains\Projects\Models\ProjectMilestone;
use App\Rules\BelongsToCompany;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Incoming payload for writing an agreement. The company, the number, the
 * status and everything about signing are decided by the server.
 */
class AgreementsRequest extends FormRequest
{
    /**
     * Access is settled by the agreement policy in the controller.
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
            'title' => ['required', 'string', 'max:255'],
            'customer_id' => ['required', new BelongsToCompany('customers', $this->header('company'))],
            'project_id' => ['nullable', Rule::exists('projects', 'id')
                ->where('company_id', $this->header('company'))
                ->where('customer_id', $this->input('customer_id'))
                ->whereNull('deleted_at')],
            'estimate_id' => ['nullable', Rule::exists('estimates', 'id')
                ->where('company_id', $this->header('company'))
                ->where('customer_id', $this->input('customer_id'))],
            'duration_days' => ['nullable', 'integer', 'min:1', 'max:'.ProjectMilestone::MAX_DAYS],
            'template_id' => ['nullable', new BelongsToCompany('agreement_templates', $this->header('company'))],
            'body' => [$this->input('template_id') || $this->isMethod('PUT') && ! $this->has('body') ? 'nullable' : 'required', 'string', 'max:500000'],
            'start_date' => ['required', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'value' => ['nullable', 'integer', 'min:0'],
            'currency_id' => ['nullable', 'integer', 'exists:currencies,id'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getAgreementPayload(): array
    {
        $payload = $this->safe()->only([
            'title', 'customer_id', 'project_id', 'estimate_id', 'template_id', 'body',
            'start_date', 'end_date', 'duration_days', 'value', 'currency_id',
        ]);

        // On an update, a body left out keeps the text there is.
        if (! isset($payload['body']) && $this->isMethod('PUT')) {
            unset($payload['body']);
        }

        return $payload;
    }
}
