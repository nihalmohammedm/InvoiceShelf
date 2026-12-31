<?php

namespace App\Domains\Agreements\Models;

use App\Domains\Accounts\Models\Company;
use App\Domains\Accounts\Models\User;
use App\Domains\Contacts\Models\Customer;
use App\Domains\Money\Models\Currency;
use App\Domains\Projects\Models\Project;
use App\Domains\Sales\Models\Estimate;
use App\Support\SafeOrderBy;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A service agreement between the company and one customer.
 *
 * It is written as a draft, sent, and then answered by the customer. Once
 * signed, the text the customer agreed to is kept in `signed_body`, so editing
 * a template or the customer's details afterwards never changes what was
 * signed.
 */
class Agreement extends Model
{
    use HasFactory;

    public const STATUS_DRAFT = 'DRAFT';

    public const STATUS_SENT = 'SENT';

    public const STATUS_VIEWED = 'VIEWED';

    public const STATUS_SIGNED = 'SIGNED';

    public const STATUS_DECLINED = 'DECLINED';

    public const STATUS_EXPIRED = 'EXPIRED';

    public const STATUS_TERMINATED = 'TERMINATED';

    public const STATUSES = [
        self::STATUS_DRAFT,
        self::STATUS_SENT,
        self::STATUS_VIEWED,
        self::STATUS_SIGNED,
        self::STATUS_DECLINED,
        self::STATUS_EXPIRED,
        self::STATUS_TERMINATED,
    ];

    /**
     * Prefix of the number every agreement is given, such as SA-0001.
     */
    public const NUMBER_PREFIX = 'SA-';

    protected $table = 'agreements';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'value' => 'integer',
            'duration_days' => 'integer',
            'sequence_number' => 'integer',
            'sent_at' => 'datetime',
            'viewed_at' => 'datetime',
            'signed_at' => 'datetime',
            'declined_at' => 'datetime',
            'terminated_at' => 'datetime',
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

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id', 'id')->withTrashed();
    }

    public function estimate(): BelongsTo
    {
        return $this->belongsTo(Estimate::class, 'estimate_id', 'id');
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(AgreementTemplate::class, 'template_id', 'id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creator_id', 'id');
    }

    public function currency(): BelongsTo
    {
        return $this->belongsTo(Currency::class, 'currency_id', 'id');
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    /**
     * Waiting for the customer's answer.
     */
    public function isAwaitingAnswer(): bool
    {
        return in_array($this->status, [self::STATUS_SENT, self::STATUS_VIEWED], true);
    }

    public function scopeWhereCompany(Builder $query): void
    {
        $query->where($this->qualifyColumn('company_id'), request()->header('company'));
    }

    public function scopeApplyFilters(Builder $query, array $filters): void
    {
        $filters = collect($filters);

        if ($search = $filters->get('search')) {
            $query->where(function (Builder $query) use ($search): void {
                $query->where($this->qualifyColumn('title'), 'LIKE', '%'.$search.'%')
                    ->orWhere($this->qualifyColumn('agreement_number'), 'LIKE', '%'.$search.'%');
            });
        }

        if ($customerId = $filters->get('customer_id')) {
            $query->where($this->qualifyColumn('customer_id'), $customerId);
        }

        if ($projectId = $filters->get('project_id')) {
            $query->where($this->qualifyColumn('project_id'), $projectId);
        }

        if (in_array($status = $filters->get('status'), self::STATUSES, true)) {
            $query->where($this->qualifyColumn('status'), $status);
        }

        $sortField = $filters->get('orderByField');
        $sortDirection = $filters->get('orderBy');

        if ($sortField || $sortDirection) {
            SafeOrderBy::apply($query, $sortField ?: 'created_at', $sortDirection ?: 'desc', 'created_at');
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
