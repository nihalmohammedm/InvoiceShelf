<?php

namespace App\Domains\Projects\Http\Controllers;

use App\Domains\Projects\Application\ProjectService;
use App\Domains\Projects\Http\Requests\DeleteProjectsRequest;
use App\Domains\Projects\Http\Requests\ProjectsRequest;
use App\Domains\Projects\Http\Resources\ProjectResource;
use App\Domains\Projects\Models\Project;
use App\Platform\Http\Controller;
use Illuminate\Http\Request;

/**
 * Endpoints for the projects of the active company.
 */
class ProjectsController extends Controller
{
    private const DEFAULT_LIMIT = 10;

    public function __construct(
        private readonly ProjectService $projects,
    ) {}

    public function index(Request $request)
    {
        $this->authorize('viewAny', Project::class);

        $projects = Project::query()
            ->whereCompany()
            ->with(['customer', 'currency', 'unit'])
            ->applyFilters($request->all())
            ->latest()
            ->paginateData($request->input('limit', self::DEFAULT_LIMIT));

        return ProjectResource::collection($projects);
    }

    public function show(Project $project)
    {
        $this->authorize('view', $project);

        $project->load(['customer', 'currency', 'unit']);

        return (new ProjectResource($project))->additional([
            'meta' => ['summary' => $this->projects->summary($project)],
        ]);
    }

    public function store(ProjectsRequest $request)
    {
        $this->authorize('create', Project::class);

        $project = $this->projects->create(
            $request->getProjectPayload(),
            (int) $request->header('company'),
            (int) $request->user()->getAuthIdentifier(),
        );

        return new ProjectResource($project);
    }

    public function update(ProjectsRequest $request, Project $project)
    {
        $this->authorize('update', $project);

        return new ProjectResource($this->projects->update($project, $request->getProjectPayload()));
    }

    /**
     * Drop a batch of projects. Ids of another company are skipped quietly,
     * and a project with invoices refuses the whole request.
     */
    public function delete(DeleteProjectsRequest $request)
    {
        $this->authorize('delete multiple projects');

        $own = Project::query()
            ->whereCompany()
            ->whereIn('id', $request->input('ids'))
            ->get();

        foreach ($own as $project) {
            $this->authorize('delete', $project);
        }

        foreach ($own as $project) {
            $this->projects->delete($project);
        }

        return response()->json(['success' => true]);
    }
}
