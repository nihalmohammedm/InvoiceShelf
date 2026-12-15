<?php

namespace App\Platform\Mcp\Presenters;

use App\Domains\Accounts\Models\CompanySetting;
use App\Domains\Projects\Models\Project;

final class ProjectPresenter
{
    /**
     * @return array<string, mixed>
     */
    public static function summary(Project $project): array
    {
        return [
            'id' => $project->id,
            'name' => $project->name,
            'description' => Text::plain($project->description),
            'customer' => $project->customer ? ['id' => $project->customer->id, 'name' => $project->customer->name] : null,
            'billing_type' => $project->billing_type,
            'rate' => $project->rate === null ? null : Money::of($project->rate, $project->currency_id),
            'unit' => $project->unit?->name,
            'budget' => $project->budget_amount === null ? null : Money::of($project->budget_amount, CompanySetting::getSetting('currency', $project->company_id)),
            'status' => $project->status,
            'start_date' => Date::of($project, 'start_date'),
            'end_date' => Date::of($project, 'end_date'),
            'app_url' => Link::to("projects/{$project->id}/view"),
        ];
    }
}
