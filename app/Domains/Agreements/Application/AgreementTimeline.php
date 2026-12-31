<?php

namespace App\Domains\Agreements\Application;

use App\Domains\Agreements\Models\Agreement;
use App\Domains\Projects\Models\ProjectMilestone;
use App\Domains\Sales\Models\Estimate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Where an agreement's scope and timeline come from: the estimate it follows,
 * the stages of its project and the time they take. The project's own time
 * wins over the one written on the agreement. Once sent, the agreement keeps
 * the time it was sent with, whatever happens to the project.
 */
class AgreementTimeline
{
    /**
     * The agreement's estimate, or else its project's. One made out to another
     * customer is never used, so its lines cannot end up in this agreement.
     */
    public function estimate(Agreement $agreement): ?Estimate
    {
        $estimate = $agreement->estimate ?? ($agreement->isDraft() ? $agreement->project?->estimate : null);

        return $estimate !== null && (int) $estimate->customer_id === (int) $agreement->customer_id ? $estimate : null;
    }

    /**
     * @return Collection<int, ProjectMilestone>
     */
    public function milestones(Agreement $agreement): Collection
    {
        return $agreement->project?->milestones ?? new Collection;
    }

    public function durationDays(Agreement $agreement): ?int
    {
        if (! $agreement->isDraft()) {
            return $agreement->duration_days;
        }

        return $agreement->project?->durationDays() ?? $agreement->duration_days;
    }

    public function completionDate(Agreement $agreement): ?Carbon
    {
        $days = $this->durationDays($agreement);

        return $days === null ? null : $agreement->start_date?->copy()->addDays($days);
    }
}
