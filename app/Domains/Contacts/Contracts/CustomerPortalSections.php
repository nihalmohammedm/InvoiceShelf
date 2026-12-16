<?php

namespace App\Domains\Contacts\Contracts;

use App\Domains\Contacts\Models\Customer;

interface CustomerPortalSections
{
    /**
     * Whether anything has been sent to this customer that the portal's
     * agreements page would show, so the menu offers it only then.
     */
    public function hasAgreements(Customer $customer): bool;
}
