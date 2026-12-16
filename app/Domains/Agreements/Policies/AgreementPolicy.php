<?php

namespace App\Domains\Agreements\Policies;

use App\Domains\Accounts\Models\User;
use App\Domains\Agreements\Models\Agreement;
use Illuminate\Auth\Access\HandlesAuthorization;
use Silber\Bouncer\BouncerFacade;

/**
 * Who may work with agreements. Every decision about an existing row pairs a
 * Bouncer ability with acting in that row's company.
 */
class AgreementPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return BouncerFacade::can('view-agreement', Agreement::class);
    }

    public function view(User $user, Agreement $agreement): bool
    {
        return BouncerFacade::can('view-agreement', $agreement) && $user->isActingIn($agreement->company_id);
    }

    public function create(User $user): bool
    {
        return BouncerFacade::can('create-agreement', Agreement::class);
    }

    public function update(User $user, Agreement $agreement): bool
    {
        return BouncerFacade::can('edit-agreement', $agreement) && $user->isActingIn($agreement->company_id);
    }

    public function delete(User $user, Agreement $agreement): bool
    {
        return BouncerFacade::can('delete-agreement', $agreement) && $user->isActingIn($agreement->company_id);
    }

    public function restore(User $user, Agreement $agreement): bool
    {
        return $this->delete($user, $agreement);
    }

    public function forceDelete(User $user, Agreement $agreement): bool
    {
        return $this->delete($user, $agreement);
    }

    /**
     * Sending an agreement to its customer.
     */
    public function send(User $user, Agreement $agreement): bool
    {
        return BouncerFacade::can('send-agreement', $agreement) && $user->isActingIn($agreement->company_id);
    }

    public function deleteMultiple(User $user): bool
    {
        return BouncerFacade::can('delete-agreement', Agreement::class);
    }
}
