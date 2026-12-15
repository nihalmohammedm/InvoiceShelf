<?php

namespace App\Domains\Projects\Application;

use App\Domains\Projects\Models\Project;
use App\Domains\Projects\Models\TimeEntry;
use App\Domains\Sales\Models\Invoice;
use Illuminate\Validation\ValidationException;

/**
 * Everything the application does with time entries: logging them, keeping a
 * billed one fixed, and tying them to the invoice that bills them.
 */
class TimeEntryService
{
    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws ValidationException
     */
    public function create(array $payload, int $companyId, int $userId): TimeEntry
    {
        $project = Project::query()->findOrFail($payload['project_id']);

        $this->assertLoggable($project);

        $payload['company_id'] = $companyId;
        $payload['user_id'] = $userId;
        $payload['billable'] ??= true;

        // The rate in force today; an hourly project's rate is the hourly rate.
        if (! array_key_exists('hourly_rate', $payload) || $payload['hourly_rate'] === null) {
            $payload['hourly_rate'] = $project->billing_type === Project::BILLING_HOURLY ? $project->rate : null;
        }

        return TimeEntry::query()->create($payload)->load(['project', 'user', 'invoice']);
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws ValidationException
     */
    public function update(TimeEntry $entry, array $payload): TimeEntry
    {
        $this->assertNotBilled($entry);

        if ((int) ($payload['project_id'] ?? $entry->project_id) !== (int) $entry->project_id) {
            $this->assertLoggable(Project::query()->findOrFail($payload['project_id']));
        }

        $entry->update($payload);

        return $entry->fresh(['project', 'user', 'invoice']);
    }

    /**
     * @throws ValidationException
     */
    public function delete(TimeEntry $entry): void
    {
        $this->assertNotBilled($entry);

        $entry->delete();
    }

    /**
     * Make an invoice bill exactly these entries: the ones named are tied to
     * it and any it billed before that are let go. The request has already
     * checked that each belongs to the invoice's project and is free to bill.
     *
     * @param  array<int, int|string>  $ids
     */
    public function syncInvoice(Invoice $invoice, array $ids): void
    {
        $ids = array_map('intval', $ids);

        TimeEntry::query()
            ->where('invoice_id', $invoice->id)
            ->whereNotIn('id', $ids)
            ->update(['invoice_id' => null]);

        TimeEntry::query()
            ->where('company_id', $invoice->company_id)
            ->whereIn('id', $ids)
            ->update(['invoice_id' => $invoice->id]);
    }

    /**
     * @throws ValidationException
     */
    private function assertLoggable(Project $project): void
    {
        if ($project->status === Project::STATUS_COMPLETED) {
            throw ValidationException::withMessages([
                'project_id' => ['time_entry_project_completed'],
            ]);
        }
    }

    /**
     * @throws ValidationException
     */
    private function assertNotBilled(TimeEntry $entry): void
    {
        if ($entry->isBilled()) {
            throw ValidationException::withMessages([
                'id' => ['time_entry_is_billed'],
            ]);
        }
    }
}
