<?php

namespace App\Domains\Agreements\Policies;

use App\Domains\Accounts\Models\User;
use App\Domains\Agreements\Models\Agreement;
use App\Domains\Agreements\Models\AgreementTemplate;
use Illuminate\Auth\Access\HandlesAuthorization;
use Silber\Bouncer\BouncerFacade;

/**
 * Who may work with agreement templates. Templates have no abilities of their
 * own: seeing them rests on viewing agreements, and writing or removing one
 * on editing agreements, since they are the text agreements are written from.
 */
class AgreementTemplatePolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return BouncerFacade::can('view-agreement', Agreement::class);
    }

    public function view(User $user, AgreementTemplate $template): bool
    {
        return BouncerFacade::can('view-agreement', Agreement::class) && $user->isActingIn($template->company_id);
    }

    public function create(User $user): bool
    {
        return BouncerFacade::can('edit-agreement', Agreement::class);
    }

    public function update(User $user, AgreementTemplate $template): bool
    {
        return BouncerFacade::can('edit-agreement', Agreement::class) && $user->isActingIn($template->company_id);
    }

    public function delete(User $user, AgreementTemplate $template): bool
    {
        return $this->update($user, $template);
    }
}
