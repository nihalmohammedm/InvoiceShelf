<?php

namespace Database\Factories;

use App\Domains\Accounts\Models\User;
use App\Domains\Agreements\Models\AgreementTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

class AgreementTemplateFactory extends Factory
{
    protected $model = AgreementTemplate::class;

    public function definition(): array
    {
        return [
            'company_id' => User::find(1)->companies()->first()->id,
            'name' => $this->faker->words(3, true),
            'body' => '<p>This agreement is between {COMPANY_NAME} and {CUSTOMER_NAME}.</p>',
        ];
    }
}
