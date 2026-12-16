<?php

namespace Database\Factories;

use App\Domains\Accounts\Models\User;
use App\Domains\Agreements\Models\Agreement;
use App\Domains\Contacts\Models\Customer;
use App\Support\PublicToken;
use Illuminate\Database\Eloquent\Factories\Factory;

class AgreementFactory extends Factory
{
    protected $model = Agreement::class;

    public function definition(): array
    {
        $companyId = User::find(1)->companies()->first()->id;
        $sequence = $this->faker->unique()->numberBetween(1, 999999);

        return [
            'company_id' => $companyId,
            'customer_id' => Customer::factory()->state(['company_id' => $companyId]),
            'title' => $this->faker->words(3, true),
            'body' => '<p>Services for {CUSTOMER_NAME}.</p>',
            'status' => Agreement::STATUS_DRAFT,
            'sequence_number' => $sequence,
            'agreement_number' => Agreement::NUMBER_PREFIX.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT),
            'start_date' => '2026-01-01',
            'end_date' => '2026-12-31',
            'unique_hash' => PublicToken::make(),
        ];
    }
}
