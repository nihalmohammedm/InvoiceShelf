<?php

namespace App\Domains\Projects\Models;

use App\Domains\Accounts\Models\Company;
use App\Domains\Accounts\Models\User;
use App\Domains\Sales\Models\Invoice;
use App\Support\SafeOrderBy;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Time someone logged against a project.
 *
 * `hourly_rate` is the rate in minor units of the project's currency, copied
 * from the project when the entry is made so a later change of the project's
 * rate does not reprice work already done. An entry is billed once a live
 * invoice names it; an entry whose invoice was deleted is free again.
 */
class TimeEntry extends Model
{
    use HasFactory;

    public const MAX_MINUTES = 1440;

    protected $table = 'time_entries';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'entry_date' => 'date',
            'minutes' => 'integer',
            'billable' => 'boolean',
            'hourly_rate' => 'integer',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id', 'id');
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id', 'id')->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id', 'id');
    }

    /**
     * The live invoice billing this entry; a deleted invoice does not count.
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'invoice_id', 'id');
    }

    public function isBilled(): bool
    {
        return $this->invoice_id !== null && $this->invoice !== null;
    }

    /**
     * What the entry is worth: the minutes at the stored rate, in minor units.
     */
    public function amount(): ?int
    {
        return $this->hourly_rate === null
            ? null
            : (int) round($this->minutes * $this->hourly_rate / 60);
    }

    public function scopeWhereCompany(Builder $query): void
    {
        $query->where($this->qualifyColumn('company_id'), request()->header('company'));
    }

    /**
     * Not billed by any live invoice.
     */
    public function scopeUnbilled(Builder $query): void
    {
        $query->where(function (Builder $query): void {
            $query->whereNull($this->qualifyColumn('invoice_id'))->orWhereDoesntHave('invoice');
        });
    }

    /**
     * `limit=all` opts out of pagination and returns the plain collection.
     *
     * @return Collection|LengthAwarePaginator
     */
    public function scopePaginateData(Builder $query, string $limit)
    {
        return $limit === 'all' ? $query->get() : $query->paginate($limit);
    }

    public function scopeApplyFilters(Builder $query, array $filters): void
    {
        $filters = collect($filters);

        if ($projectId = $filters->get('project_id')) {
            $query->where($this->qualifyColumn('project_id'), $projectId);
        }

        if ($userId = $filters->get('user_id')) {
            $query->where($this->qualifyColumn('user_id'), $userId);
        }

        if ($from = $filters->get('from_date')) {
            $query->whereDate($this->qualifyColumn('entry_date'), '>=', $from);
        }

        if ($to = $filters->get('to_date')) {
            $query->whereDate($this->qualifyColumn('entry_date'), '<=', $to);
        }

        if (($billable = $filters->get('billable')) !== null && $billable !== '') {
            $query->where($this->qualifyColumn('billable'), filter_var($billable, FILTER_VALIDATE_BOOLEAN));
        }

        if (($billed = $filters->get('billed')) !== null && $billed !== '') {
            filter_var($billed, FILTER_VALIDATE_BOOLEAN)
                ? $query->whereHas('invoice')
                : $query->unbilled();
        }

        // What an invoice form may offer: entries nobody has billed, plus the
        // ones this very invoice already bills (0 for an invoice not saved yet).
        if (($forInvoice = $filters->get('available_for_invoice')) !== null && $forInvoice !== '') {
            $query->where(function (Builder $query) use ($forInvoice): void {
                $query->unbilled();

                if ((int) $forInvoice > 0) {
                    $query->orWhere($this->qualifyColumn('invoice_id'), (int) $forInvoice);
                }
            });
        }

        $sortField = $filters->get('orderByField');
        $sortDirection = $filters->get('orderBy');

        if ($sortField || $sortDirection) {
            SafeOrderBy::apply($query, $sortField ?: 'entry_date', $sortDirection ?: 'desc', 'entry_date');
        }
    }
}
