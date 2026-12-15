<?php

namespace Database\Factories;

use App\Domains\Accounts\Models\User;
use App\Domains\Contacts\Models\Customer;
use App\Domains\Projects\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

class ProjectFactory extends Factory
{
    protected $model = Project::class;

    public function definition(): array
    {
        $companyId = User::find(1)->companies()->first()->id;

        return [
            'name' => $this->faker->words(3, true),
            'description' => $this->faker->sentence(),
            'company_id' => $companyId,
            'customer_id' => Customer::factory()->state(['company_id' => $companyId]),
            'billing_type' => Project::BILLING_HOURLY,
            'rate' => $this->faker->numberBetween(2000, 20000),
            'status' => Project::STATUS_ACTIVE,
        ];
    }
}
