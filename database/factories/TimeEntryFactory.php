<?php

namespace Database\Factories;

use App\Domains\Accounts\Models\User;
use App\Domains\Projects\Models\Project;
use App\Domains\Projects\Models\TimeEntry;
use Illuminate\Database\Eloquent\Factories\Factory;

class TimeEntryFactory extends Factory
{
    protected $model = TimeEntry::class;

    public function definition(): array
    {
        $companyId = User::find(1)->companies()->first()->id;

        return [
            'company_id' => $companyId,
            'project_id' => Project::factory()->state(['company_id' => $companyId]),
            'user_id' => 1,
            'entry_date' => now()->toDateString(),
            'minutes' => $this->faker->numberBetween(15, 480),
            'note' => $this->faker->sentence(),
            'billable' => true,
            'hourly_rate' => 7500,
        ];
    }
}
