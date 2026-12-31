<?php

namespace App\Domains\Projects\Application;

use App\Domains\Contacts\Models\Customer;
use App\Domains\Projects\Models\Project;
use App\Domains\Projects\Models\TimeEntry;
use App\Domains\Sales\Models\Invoice;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Everything the application does with projects: writing them, working out
 * what has been billed on them, and deciding when one may be deleted.
 */
class ProjectService
{
    /** What a project is returned with. */
    public const RELATIONS = ['customer', 'currency', 'unit', 'estimate.items', 'milestones'];

    /**
     * @param  array<string, mixed>  $payload
     */
    public function create(array $payload, int $companyId, int $creatorId): Project
    {
        $payload['company_id'] = $companyId;
        $payload['creator_id'] = $creatorId;
        $payload['currency_id'] ??= Customer::query()->find($payload['customer_id'])?->currency_id;

        $milestones = Arr::pull($payload, 'milestones');

        return DB::transaction(function () use ($payload, $milestones): Project {
            $project = Project::query()->create($payload);
            $this->syncMilestones($project, $milestones);

            return $project->fresh(self::RELATIONS);
        });
    }

    /**
     * A project stays with its customer once invoices exist for it: moving it
     * would leave those invoices billing a different customer than their
     * project.
     *
     * @param  array<string, mixed>  $payload
     *
     * @throws ValidationException
     */
    public function update(Project $project, array $payload): Project
    {
        if (
            isset($payload['customer_id'])
            && (int) $payload['customer_id'] !== (int) $project->customer_id
            && $project->invoices()->exists()
        ) {
            throw ValidationException::withMessages([
                'customer_id' => ['project_customer_cannot_be_changed'],
            ]);
        }

        $milestones = Arr::pull($payload, 'milestones');

        return DB::transaction(function () use ($project, $payload, $milestones): Project {
            $project->update($payload);
            $this->syncMilestones($project, $milestones);

            return $project->fresh(self::RELATIONS);
        });
    }

    /**
     * The stages are written wholesale, in the order given. Null means the
     * request did not mention them, and leaves them as they are.
     *
     * @param  array<int, array<string, mixed>>|null  $milestones
     */
    private function syncMilestones(Project $project, ?array $milestones): void
    {
        if ($milestones === null) {
            return;
        }

        $project->milestones()->delete();

        foreach (array_values($milestones) as $position => $milestone) {
            $project->milestones()->create([
                'position' => $position,
                'name' => $milestone['name'],
                'description' => $milestone['description'] ?? null,
                'duration_days' => $milestone['duration_days'],
                'estimated_hours' => $milestone['estimated_hours'] ?? null,
            ]);
        }
    }

    /**
     * A project that has been billed or has time logged can only be completed,
     * never deleted.
     *
     * @throws ValidationException
     */
    public function delete(Project $project): void
    {
        if ($project->invoices()->withTrashed()->exists()) {
            throw ValidationException::withMessages([
                'ids' => ['project_has_invoices'],
            ]);
        }

        if (TimeEntry::query()->where('project_id', $project->id)->exists()) {
            throw ValidationException::withMessages([
                'ids' => ['project_has_time_entries'],
            ]);
        }

        $project->delete();
    }

    /**
     * What has been billed and paid on the project, in the company's base
     * currency (the `base_*` columns), and how much of the budget is left. The
     * budget is stated in that same currency. Drafts are not billed yet, and a
     * credit note, being negative, takes its amount back off.
     *
     * Time is counted in minutes. `unbilled_amount` is the value of the
     * billable, not yet billed time at each entry's own rate, in the project's
     * currency; entries without a rate add nothing to it.
     *
     * @return array{invoice_count: int, billed: int, paid: int, due: int, budget_remaining: int|null, logged_minutes: int, unbilled_minutes: int, unbilled_amount: int}
     */
    public function summary(Project $project): array
    {
        $billed = $project->invoices()
            ->where('status', '!=', Invoice::STATUS_DRAFT);

        $totals = (clone $billed)
            ->selectRaw('count(*) as invoice_count, coalesce(sum(base_total), 0) as billed, coalesce(sum(base_due_amount), 0) as due')
            ->toBase()
            ->first();

        $billedTotal = (int) $totals->billed;
        $due = (int) $totals->due;

        $entries = TimeEntry::query()->where('project_id', $project->id);
        $unbilled = (clone $entries)->where('billable', true)->unbilled()->get(['minutes', 'hourly_rate']);

        return [
            'invoice_count' => (int) $totals->invoice_count,
            'billed' => $billedTotal,
            'paid' => $billedTotal - $due,
            'due' => $due,
            'budget_remaining' => $project->budget_amount === null
                ? null
                : $project->budget_amount - $billedTotal,
            'logged_minutes' => (int) (clone $entries)->sum('minutes'),
            'unbilled_minutes' => (int) $unbilled->sum('minutes'),
            'unbilled_amount' => (int) $unbilled->sum(fn (TimeEntry $entry) => $entry->amount() ?? 0),
        ];
    }
}
