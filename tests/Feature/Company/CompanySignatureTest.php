<?php

use App\Domains\Accounts\Models\Company;
use App\Domains\Accounts\Models\User;
use App\Domains\Agreements\Models\Agreement;
use App\Domains\Contacts\Models\Customer;
use Illuminate\Support\Facades\Artisan;
use Laravel\Sanctum\Sanctum;

use function Pest\Laravel\get;
use function Pest\Laravel\postJson;
use function Pest\Laravel\putJson;

const SIGNATURE_PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $this->user = User::find(1);
    $this->company = $this->user->companies()->first();
    $this->withHeaders(['company' => $this->company->id]);
    Sanctum::actingAs($this->user, ['*']);
});

function uploadSignature(string $name = 'signature.png', array $extra = [])
{
    return postJson('/api/v1/company/upload-signature', array_merge([
        'company_signature' => json_encode(['name' => $name, 'data' => 'data:image/png;base64,'.SIGNATURE_PNG]),
    ], $extra));
}

test('the company uploads a signature, kept apart from its logo and returned with the company', function () {
    uploadSignature()->assertOk()->assertJsonPath('success', true)->assertJsonStructure(['signature']);

    $company = $this->company->fresh();

    expect($company->getFirstMedia('signature'))->not->toBeNull()
        ->and($company->getFirstMedia('logo'))->toBeNull()
        ->and($company->signature)->toContain('signature')
        ->and($company->signature_path)->not->toBeNull();

    putJson('/api/v1/company', ['name' => $this->company->name, 'address' => ['country_id' => 1]])
        ->assertOk()
        ->assertJsonPath('data.signature', $company->signature);
});

test('uploading again replaces the signature, and the removal flag drops it', function () {
    uploadSignature('first.png')->assertOk();
    uploadSignature('second.png')->assertOk();

    expect($this->company->fresh()->getMedia('signature'))->toHaveCount(1)
        ->and($this->company->fresh()->getFirstMedia('signature')->file_name)->toBe('second.png');

    postJson('/api/v1/company/upload-signature', ['is_company_signature_removed' => 'true'])->assertOk();

    expect($this->company->fresh()->signature)->toBeNull();
});

test('keeping the signature while saving the rest does not clear it', function () {
    uploadSignature()->assertOk();

    postJson('/api/v1/company/upload-signature', ['is_company_signature_removed' => 'false'])->assertOk();

    expect($this->company->fresh()->signature)->not->toBeNull();
});

test('only an image of an accepted type is taken, and under a name no web server would run', function () {
    uploadSignature('signature.gif')->assertStatus(422);
    uploadSignature('signature.svg')->assertStatus(422);

    uploadSignature('shell.php.png')->assertOk();

    expect($this->company->fresh()->getFirstMedia('signature')->file_name)->toBe('shell-php.png');
});

test('only the owner of the company can change its signature', function () {
    $other = User::factory()->create();
    $other->companies()->attach($this->company->id);
    Sanctum::actingAs($other, ['*']);

    uploadSignature()->assertForbidden();

    expect($this->company->fresh()->signature)->toBeNull();
});

test('the signature is printed on the company side of an agreement, on the page and in the staff view', function () {
    uploadSignature()->assertOk();

    $customer = Customer::factory()->create(['email' => 'client@example.test']);
    $agreement = Agreement::factory()->create(['customer_id' => $customer->id, 'status' => Agreement::STATUS_SENT, 'body' => '<p>Work</p>']);

    $url = $this->company->fresh()->signature;

    get("customer/agreements/view/{$agreement->unique_hash}")->assertOk()->assertSee($url, false);
    get("customer/agreements/pdf/{$agreement->unique_hash}")->assertOk();

    Company::query()->find($this->company->id)->clearMediaCollection('signature');

    get("customer/agreements/view/{$agreement->unique_hash}")->assertOk()->assertDontSee($url, false);
});
