<?php

namespace App\Adapters\Contacts;

use App\Domains\Agreements\Models\Agreement;
use App\Domains\Contacts\Contracts\CustomerPortalSections;
use App\Domains\Contacts\Models\Customer;

class EloquentCustomerPortalSections implements CustomerPortalSections
{
    public function hasAgreements(Customer $customer): bool
    {
        return Agreement::query()
            ->where('company_id', $customer->company_id)
            ->where('customer_id', $customer->id)
            ->where('status', '<>', Agreement::STATUS_DRAFT)
            ->exists();
    }
}
