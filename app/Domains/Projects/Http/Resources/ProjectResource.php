<?php

namespace App\Domains\Projects\Http\Resources;

use App\Domains\Contacts\Http\Resources\CustomerResource;
use App\Domains\Money\Http\Resources\CurrencyResource;
use App\Domains\Catalog\Http\Resources\UnitResource;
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
            'status' => $this->status,
            'start_date' => $this->start_date?->toDateString(),
            'end_date' => $this->end_date?->toDateString(),
            'company_id' => $this->company_id,
            'creator_id' => $this->creator_id,
            'created_at' => $this->created_at,
            'customer' => $this->whenLoaded('customer', fn () => new CustomerResource($this->customer)),
            'currency' => $this->whenLoaded('currency', fn () => new CurrencyResource($this->currency)),
            'unit' => $this->whenLoaded('unit', fn () => new UnitResource($this->unit)),
        ];
    }
}
