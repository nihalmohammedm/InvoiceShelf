<?php

namespace App\Platform\Mcp\Tools\Projects;

use App\Domains\Projects\Models\Project;
use App\Platform\Mcp\McpContext;
use App\Platform\Mcp\Presenters\ProjectPresenter;
use App\Platform\Mcp\Tools\Concerns\Paginates;
use App\Platform\Mcp\Tools\McpTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;
use Laravel\Mcp\Server\Tools\Annotations\IsOpenWorld;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('search_projects')]
#[Title('Search projects')]
#[Description('Find the projects (pieces of work billed to a customer, hourly, for a fixed fee or on a retainer) by name or description, optionally for one customer or one status. Returns each project with its customer, billing type, rate, budget and status.')]
#[IsReadOnly]
#[IsIdempotent]
#[IsDestructive(false)]
#[IsOpenWorld(false)]
class SearchProjectsTool extends McpTool
{
    use Paginates;

    protected function ability(McpContext $context): ?array
    {
        return ['viewAny', Project::class];
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->description('Words to look for in the name or description. Leave out to list every project.'),
            'customer_id' => $schema->integer()->description('Only the projects of this customer (see search_customers).'),
            'status' => $schema->string()->enum(Project::STATUSES)->description('Only projects with this status.'),
            ...$this->pageSchema($schema),
        ];
    }

    public function handle(Request $request, McpContext $context): ResponseFactory
    {
        $query = Project::query()
            ->with(['customer', 'unit'])
            ->where('company_id', $context->company->id)
            ->orderBy('name')
            ->orderBy('id');

        foreach (preg_split('/\s+/', trim((string) $request->get('query')), -1, PREG_SPLIT_NO_EMPTY) as $term) {
            $needle = '%'.$term.'%';
            $query->where(fn ($where) => $where->where('name', 'LIKE', $needle)->orWhere('description', 'LIKE', $needle));
        }

        if ($customerId = $request->get('customer_id')) {
            $query->where('customer_id', (int) $customerId);
        }

        if (in_array($status = $request->get('status'), Project::STATUSES, true)) {
            $query->where('status', $status);
        }

        $page = $this->page($query, $request, fn (Project $project) => ProjectPresenter::summary($project));

        return Response::structured(['projects' => $page['rows'], 'page' => $page['page'], 'has_more' => $page['has_more']]);
    }
}
