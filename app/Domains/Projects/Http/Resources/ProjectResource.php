<?php

namespace App\Domains\Projects\Http\Resources;

use App\Domains\Catalog\Http\Resources\UnitResource;
use App\Domains\Contacts\Http\Resources\CustomerResource;
use App\Domains\Money\Http\Resources\CurrencyResource;
use App\Domains\Projects\Models\ProjectMilestone;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A project as the admin API publishes it. The billing summary rides beside
 * it as `meta.summary` on the detail response.
 */
class ProjectResource extends JsonResource
{
    /**
     * @param  Request  $request
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'description' => $this->description,
            'customer_id' => $this->customer_id,
            'billing_type' => $this->billing_type,
            'rate' => $this->rate,
            'currency_id' => $this->currency_id,
            'unit_id' => $this->unit_id,
            'budget_amount' => $this->budget_amount,
            'budget_hours' => $this->budget_hours,
            'budget_hourly_rate' => $this->budget_hourly_rate,
            'budget_costs' => $this->budget_costs,
            'budget_buffer_percent' => $this->budget_buffer_percent,
            'budget_periods' => $this->budget_periods,
            'budget_exchange_rate' => $this->budget_exchange_rate,
            'daily_hour_limit' => $this->daily_hour_limit,
            'rush_fee_percent' => $this->rush_fee_percent,
            'out_of_scope_rate' => $this->out_of_scope_rate,
            'minimum_hours' => $this->minimum_hours,
            'weekend_rate' => $this->weekend_rate,
            'late_fee_percent' => $this->late_fee_percent,
            'status' => $this->status,
            'start_date' => $this->start_date?->toDateString(),
            'end_date' => $this->end_date?->toDateString(),
            'estimate_id' => $this->estimate_id,
            'duration_days' => $this->whenLoaded('milestones', fn () => $this->durationDays()),
            'estimated_hours' => $this->whenLoaded('milestones', fn () => $this->estimatedHours()),
            'milestones' => $this->whenLoaded('milestones', fn () => $this->milestones->map(fn (ProjectMilestone $milestone) => [
                'id' => $milestone->id,
                'name' => $milestone->name,
                'description' => $milestone->description,
                'duration_days' => $milestone->duration_days,
                'estimated_hours' => $milestone->estimated_hours,
            ])->values()),
            'estimate' => $this->whenLoaded('estimate', fn () => $this->estimate ? [
                'id' => $this->estimate->id,
                'estimate_number' => $this->estimate->estimate_number,
                'total' => (int) $this->estimate->total,
                // Lines billed at cost (server, domain...): the studio earns nothing on them.
                'consumables_total' => (int) $this->estimate->items->where('is_consumable', true)->sum('total'),
            ] : null),
            'company_id' => $this->company_id,
            'creator_id' => $this->creator_id,
            'created_at' => $this->created_at,
            'customer' => $this->whenLoaded('customer', fn () => new CustomerResource($this->customer)),
            'currency' => $this->whenLoaded('currency', fn () => new CurrencyResource($this->currency)),
            'unit' => $this->whenLoaded('unit', fn () => new UnitResource($this->unit)),
        ];
    }
}
