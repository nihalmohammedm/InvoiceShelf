<?php

namespace App\Domains\Projects\Policies;

use App\Domains\Accounts\Models\User;
use App\Domains\Projects\Models\TimeEntry;
use Illuminate\Auth\Access\HandlesAuthorization;
use Silber\Bouncer\BouncerFacade;

/**
 * Who may work with logged time.
 *
 * Everyone who may view time sees the company's entries. Changing or removing
 * one takes its own ability and being the person who logged it, unless the
 * role also holds `manage-all-time-entries`. Each decision about an existing
 * row also requires acting in that row's company.
 */
class TimeEntryPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return BouncerFacade::can('view-time-entry', TimeEntry::class);
    }

    public function view(User $user, TimeEntry $entry): bool
    {
        return BouncerFacade::can('view-time-entry', $entry) && $user->isActingIn($entry->company_id);
    }

    public function create(User $user): bool
    {
        return BouncerFacade::can('create-time-entry', TimeEntry::class);
    }

    public function update(User $user, TimeEntry $entry): bool
    {
        return BouncerFacade::can('edit-time-entry', $entry) && $this->mayChange($user, $entry);
    }

    public function delete(User $user, TimeEntry $entry): bool
    {
        return BouncerFacade::can('delete-time-entry', $entry) && $this->mayChange($user, $entry);
    }

    public function restore(User $user, TimeEntry $entry): bool
    {
        return $this->delete($user, $entry);
    }

    public function forceDelete(User $user, TimeEntry $entry): bool
    {
        return $this->delete($user, $entry);
    }

    /**
     * The model-level counterpart of the bulk removal: each entry is checked
     * on its own afterwards.
     */
    public function deleteMultiple(User $user): bool
    {
        return BouncerFacade::can('delete-time-entry', TimeEntry::class);
    }

    private function mayChange(User $user, TimeEntry $entry): bool
    {
        if (! $user->isActingIn($entry->company_id)) {
            return false;
        }

        return (int) $entry->user_id === (int) $user->id
            || BouncerFacade::can('manage-all-time-entries', TimeEntry::class);
    }
}
