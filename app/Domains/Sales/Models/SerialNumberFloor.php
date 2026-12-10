<?php

namespace App\Domains\Sales\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The highest sequence number ever used for one kind of document in a company
 * (and, when `customer_id` is not 0, for one customer). A deleted document
 * leaves its number here, so the sequence only moves forward.
 */
class SerialNumberFloor extends Model
{
    protected $table = 'serial_number_floors';

    protected $guarded = ['id'];

    public function scopeForCompany(Builder $query, int $companyId): Builder
    {
        return $query->where($this->qualifyColumn('company_id'), $companyId);
    }
}
