<?php

namespace App\Domains\Projects\Http\Requests;

use App\Domains\Projects\Models\Project;
use App\Domains\Projects\Models\ProjectMilestone;
use App\Rules\BelongsToCompany;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Incoming payload for creating or editing a project. The company and the
 * creator are stamped from the request context, never taken from the client.
 */
class ProjectsRequest extends FormRequest
{
    /**
     * Access is settled by the project policy in the controller.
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
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'customer_id' => ['required', new BelongsToCompany('customers', $this->header('company'))],
            'billing_type' => ['required', Rule::in(Project::BILLING_TYPES)],
            'rate' => ['nullable', 'integer', 'min:0'],
            'currency_id' => ['nullable', 'integer', 'exists:currencies,id'],
            'unit_id' => ['nullable', new BelongsToCompany('units', $this->header('company'))],
            'budget_amount' => ['nullable', 'integer', 'min:0'],
            'budget_hours' => ['nullable', 'numeric', 'min:0', 'max:99999'],
            'budget_hourly_rate' => ['nullable', 'integer', 'min:0'],
            'budget_costs' => ['nullable', 'integer', 'min:0'],
            'budget_buffer_percent' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'budget_periods' => ['nullable', 'integer', 'min:1', 'max:1200'],
            'budget_exchange_rate' => ['nullable', 'numeric', 'gt:0', 'max:999999999'],
            'daily_hour_limit' => ['nullable', 'numeric', 'min:0.25', 'max:24'],
            'rush_fee_percent' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'out_of_scope_rate' => ['nullable', 'integer', 'min:0'],
            'minimum_hours' => ['nullable', 'numeric', 'min:0', 'max:9999'],
            'weekend_rate' => ['nullable', 'integer', 'min:0'],
            'late_fee_percent' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'status' => ['sometimes', Rule::in(Project::STATUSES)],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'estimate_id' => ['nullable', Rule::exists('estimates', 'id')
                ->where('company_id', $this->header('company'))
                ->where('customer_id', $this->input('customer_id'))],
            'milestones' => ['sometimes', 'array', 'max:50'],
            'milestones.*.name' => ['required', 'string', 'max:255'],
            'milestones.*.description' => ['nullable', 'string', 'max:5000'],
            'milestones.*.duration_days' => ['required', 'integer', 'min:1', 'max:'.ProjectMilestone::MAX_DAYS],
            'milestones.*.estimated_hours' => ['nullable', 'numeric', 'min:0', 'max:99999'],
        ];
    }

    /**
     * The columns written to the project.
     *
     * @return array<string, mixed>
     */
    public function getProjectPayload(): array
    {
        return $this->safe()->only([
            'name', 'description', 'customer_id', 'billing_type', 'rate', 'currency_id',
            'unit_id', 'budget_amount', 'status', 'start_date', 'end_date',
            'estimate_id', 'milestones', 'daily_hour_limit', 'rush_fee_percent', 'out_of_scope_rate',
            'minimum_hours', 'weekend_rate', 'late_fee_percent',
            'budget_hours', 'budget_hourly_rate', 'budget_costs', 'budget_buffer_percent',
            'budget_periods', 'budget_exchange_rate',
        ]);
    }
}
