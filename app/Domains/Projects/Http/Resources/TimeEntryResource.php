<?php

namespace App\Domains\Projects\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A time entry as the admin API publishes it. `amount` is the minutes at the
 * stored rate in minor units, null for an entry with no rate.
 */
class TimeEntryResource extends JsonResource
{
    /**
     * @param  Request  $request
     */
    public function toArray($request): array
    {
        return [
            'id' => $this->id,
            'project_id' => $this->project_id,
            'user_id' => $this->user_id,
            'entry_date' => $this->entry_date->toDateString(),
            'minutes' => $this->minutes,
            'note' => $this->note,
            'billable' => $this->billable,
            'hourly_rate' => $this->hourly_rate,
            'amount' => $this->amount(),
            'invoice_id' => $this->isBilled() ? $this->invoice_id : null,
            'billed' => $this->isBilled(),
            'project' => $this->whenLoaded('project', fn () => [
                'id' => $this->project->id,
                'name' => $this->project->name,
                'customer_id' => $this->project->customer_id,
                'currency_id' => $this->project->currency_id,
            ]),
            'user' => $this->whenLoaded('user', fn () => [
                'id' => $this->user->id,
                'name' => $this->user->name,
            ]),
            'invoice' => $this->whenLoaded('invoice', fn () => $this->invoice ? [
                'id' => $this->invoice->id,
                'invoice_number' => $this->invoice->invoice_number,
            ] : null),
        ];
    }
}
