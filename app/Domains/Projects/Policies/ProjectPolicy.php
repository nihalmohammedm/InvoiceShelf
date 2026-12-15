<?php

namespace App\Domains\Projects\Policies;

use App\Domains\Accounts\Models\User;
use App\Domains\Projects\Models\Project;
use Illuminate\Auth\Access\HandlesAuthorization;
use Silber\Bouncer\BouncerFacade;

/**
 * Who may work with projects. Every decision about an existing row pairs a
 * Bouncer ability with acting in that row's company, so an ability granted in
 * one company never reaches another company's projects.
 */
class ProjectPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return BouncerFacade::can('view-project', Project::class);
    }

    public function view(User $user, Project $project): bool
    {
        return BouncerFacade::can('view-project', $project) && $user->isActingIn($project->company_id);
    }

    public function create(User $user): bool
    {
        return BouncerFacade::can('create-project', Project::class);
    }

    public function update(User $user, Project $project): bool
    {
        return BouncerFacade::can('edit-project', $project) && $user->isActingIn($project->company_id);
    }

    public function delete(User $user, Project $project): bool
    {
        return BouncerFacade::can('delete-project', $project) && $user->isActingIn($project->company_id);
    }

    public function restore(User $user, Project $project): bool
    {
        return $this->delete($user, $project);
    }

    public function forceDelete(User $user, Project $project): bool
    {
        return $this->delete($user, $project);
    }

    public function deleteMultiple(User $user): bool
    {
        return BouncerFacade::can('delete-project', Project::class);
    }
}
