<?php

namespace App\Domains\Projects\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One stage of a project and the time it is expected to take, in days. Stages
 * follow one another in `position` order.
 */
class ProjectMilestone extends Model
{
    /** Ten years: a guard against a typing slip, not a planning limit. */
    public const MAX_DAYS = 3650;

    protected $table = 'project_milestones';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'duration_days' => 'integer',
            'estimated_hours' => 'float',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class, 'project_id', 'id');
    }
}
