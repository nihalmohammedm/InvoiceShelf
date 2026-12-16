<?php

namespace App\Domains\Agreements\Models;

use App\Domains\Accounts\Models\Company;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Reusable text an agreement starts from. Placeholders such as
 * `{CUSTOMER_NAME}` in it are filled in when the agreement is shown.
 */
class AgreementTemplate extends Model
{
    use HasFactory;

    protected $table = 'agreement_templates';

    protected $guarded = ['id'];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'company_id', 'id');
    }

    public function scopeWhereCompany(Builder $query): void
    {
        $query->where($this->qualifyColumn('company_id'), request()->header('company'));
    }
}
