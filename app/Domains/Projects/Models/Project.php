<?php

namespace App\Domains\Projects\Models;

use App\Domains\Accounts\Models\Company;
use App\Domains\Accounts\Models\User;
use App\Domains\Catalog\Models\Unit;
use App\Domains\Contacts\Models\Customer;
use App\Domains\Money\Models\Currency;
use App\Domains\Sales\Models\Estimate;
use App\Domains\Sales\Models\Invoice;
use App\Support\SafeOrderBy;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A piece of work a customer is billed for: hourly, for a fixed fee or on a
 * retainer.
 *
 * `rate` is the hourly rate, the fixed fee or the retainer amount depending on
 * the billing type, in minor units of the project's currency. The billing type
 * only drives defaults and labels; the invoice arithmetic does not know it.
 *
 * The hour limits, the fees and the weekend and out-of-scope rates are terms
 * for the project's agreement. Nothing is limited or charged because of them.
 *
 * The `budget_*` columns besides `budget_amount` are what the budget was worked
 * out from on the form, kept so the calculation can be opened again. The budget
 * itself is whatever `budget_amount` says.
 */
class Project extends Model
{
    use HasFactory;
    use SoftDeletes;

    public const BILLING_HOURLY = 'hourly';

    public const BILLING_FIXED = 'fixed';

    public const BILLING_RETAINER = 'retainer';

    public const BILLING_TYPES = [
        self::BILLING_HOURLY,
        self::BILLING_FIXED,
        self::BILLING_RETAINER,
    ];

    public const STATUS_ACTIVE = 'active';

    public const STATUS_ON_HOLD = 'on_hold';

    public const STATUS_COMPLETED = 'completed';

    public const STATUSES = [
        self::STATUS_ACTIVE,
        self::STATUS_ON_HOLD,
        self::STATUS_COMPLETED,
    ];

    protected $table = 'projects';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'rate' => 'integer',
            'budget_amount' => 'integer',
            'budget_hours' => 'float',
            'budget_hourly_rate' => 'integer',
            'budget_costs' => 'integer',
            'budget_buffer_percent' => 'float',
            'budget_periods' => 'integer',
            'budget_exchange_rate' => 'float',
            'daily_hour_limit' => 'float',
            'rush_fee_percent' => 'float',
            'out_of_scope_rate' => 'integer',
            'minimum_hours' => 'float',
            'weekend_rate' => 'integer',
            'late_fee_percent' => 'float',
            'start_date' => 'date',
            'end_date' => 'date',
        ];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id', 'id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id', 'id');
    }

    /**
     * Whoever added the project. Attribution only -- it confers no access.
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id', 'id');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_id', 'id');
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id', 'id');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class, 'project_id', 'id');
    }

    /**
     * The estimate the customer accepted for this work, when there was one.
     */
    public function estimate(): BelongsTo
    {
        return $this->belongsTo(Estimate::class, 'estimate_id', 'id');
    }

    /**
     * The stages of the work, in the order they are done.
     */
    public function milestones(): HasMany
    {
        return $this->hasMany(ProjectMilestone::class, 'project_id', 'id')->orderBy('position');
    }

    /**
     * How long the work is expected to take: the stages added up, or the time
     * between the project's dates when it has no stages.
     */
    public function durationDays(): ?int
    {
        if ($this->milestones->isNotEmpty()) {
            return (int) $this->milestones->sum('duration_days');
        }

        if ($this->start_date === null || $this->end_date === null) {
            return null;
        }

        return (int) $this->start_date->diffInDays($this->end_date) ?: null;
    }

    /**
     * The hours the work is expected to take: the stages added up, or the
     * figure for the whole project when it has no stages. Null when nobody has
     * estimated them.
     */
    public function estimatedHours(): ?float
    {
        $hours = $this->milestones->isNotEmpty()
            ? (float) $this->milestones->sum('estimated_hours')
            : (float) $this->budget_hours;

        return $hours > 0 ? $hours : null;
    }

    /**
     * Restrict to the company the request is acting in.
     */
    public function scopeWhereCompany(Builder $query): void
    {
        $query->where($this->qualifyColumn('company_id'), request()->header('company'));
    }

    /**
     * Turn the listing's query string into query conditions.
     */
    public function scopeApplyFilters(Builder $query, array $filters): void
    {
        $filters = collect($filters);

        if ($search = $filters->get('search')) {
            $query->where($this->qualifyColumn('name'), 'LIKE', '%'.$search.'%');
        }

        if ($customerId = $filters->get('customer_id')) {
            $query->where($this->qualifyColumn('customer_id'), $customerId);
        }

        if ($estimateId = $filters->get('estimate_id')) {
            $query->where($this->qualifyColumn('estimate_id'), $estimateId);
        }

        if (in_array($status = $filters->get('status'), self::STATUSES, true)) {
            $query->where($this->qualifyColumn('status'), $status);
        }

        if (in_array($type = $filters->get('billing_type'), self::BILLING_TYPES, true)) {
            $query->where($this->qualifyColumn('billing_type'), $type);
        }

        $sortField = $filters->get('orderByField');
        $sortDirection = $filters->get('orderBy');

        if ($sortField || $sortDirection) {
            SafeOrderBy::apply($query, $sortField ?: 'name', $sortDirection ?: 'asc', 'created_at');
        }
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
}
