<?php

use App\Domains\Accounts\Models\Company;
use App\Domains\Accounts\Models\CompanySetting;
use App\Domains\Accounts\Models\User;
use App\Domains\Agreements\Application\AgreementClosing;
use App\Domains\Agreements\Application\AgreementDelivery;
use App\Domains\Agreements\Application\Letterhead;
use App\Domains\Agreements\Application\SignatureStamp;
use App\Domains\Agreements\Events\AgreementAnswered;
use App\Domains\Agreements\Mail\SendAgreementMail;
use App\Domains\Agreements\Mail\SendSigningCodeMail;
use App\Domains\Agreements\Models\Agreement;
use App\Domains\Agreements\Models\AgreementTemplate;
use App\Domains\Contacts\Models\Country;
use App\Domains\Contacts\Models\Customer;
use App\Platform\Mail\Models\EmailLog;
use App\Platform\Notifications\AppNotification;
use App\Platform\Pdf\Rendering\GotenbergPdfDriver;
use App\Platform\Pdf\Rendering\PdfPageSetup;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Silber\Bouncer\BouncerFacade;

use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\postJson;

beforeEach(function () {
    Artisan::call('db:seed', ['--class' => 'DatabaseSeeder', '--force' => true]);
    Artisan::call('db:seed', ['--class' => 'DemoSeeder', '--force' => true]);

    $this->user = User::find(1);
    $this->companyId = $this->user->companies()->first()->id;
    $this->customer = Customer::factory()->create(['email' => 'client@example.test', 'name' => 'Client Co']);
    $this->withHeaders(['company' => $this->companyId]);
});

function sentAgreement(Customer $customer, array $overrides = []): Agreement
{
    return Agreement::factory()->create(array_merge([
        'customer_id' => $customer->id,
        'status' => Agreement::STATUS_SENT,
        'body' => '<p>Work for {CUSTOMER_NAME}</p>',
    ], $overrides));
}

if (! function_exists('validSignature')) {
    /** A real one-pixel PNG as a data URL, the shape the signature pad sends. */
    function validSignature(): string
    {
        return 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';
    }
}

/**
 * Sign the way a customer does: ask for the code, read it from the email they
 * get, and send it back with the name and the consent box.
 *
 * @param  array<string, mixed>  $input
 */
function signWithCode(Agreement $agreement, array $input = [], array $server = [])
{
    Mail::fake();

    post(publicUrl($agreement, 'code'), ['signed_name' => 'Jane Doe']);

    $code = Mail::sent(SendSigningCodeMail::class)->first()?->data['code'];

    return post(publicUrl($agreement, 'sign'), array_merge(['signed_name' => 'Jane Doe', 'consent' => 1, 'code' => $code, 'signature' => validSignature()], $input), $server);
}

function publicUrl(Agreement $agreement, string $page = 'view'): string
{
    return "customer/agreements/{$page}/{$agreement->unique_hash}";
}

test('sending emails the customer the link, logs it and marks the agreement sent', function () {
    Mail::fake();
    Sanctum::actingAs($this->user, ['*']);
    $agreement = Agreement::factory()->create(['customer_id' => $this->customer->id]);

    $response = postJson("api/v1/agreements/{$agreement->id}/send")->assertOk()->assertJsonPath('data.status', 'SENT');

    Mail::assertSent(SendAgreementMail::class, fn ($mail) => $mail->hasTo('client@example.test')
        && str_contains($mail->data['url'], $agreement->unique_hash)
        && str_contains($mail->data['body'], $agreement->title)
        && str_contains($mail->data['subject'], $agreement->agreement_number)
        && ! preg_match('/[{:](company|title|number)\b/', $mail->data['body'].$mail->data['subject']));
    expect($agreement->fresh()->sent_at)->not->toBeNull()
        ->and($response->json('data.public_url'))->toContain($agreement->unique_hash);
});

test('sending goes to the customer on WhatsApp, not by email, when they can be reached there', function () {
    Mail::fake();
    Sanctum::actingAs($this->user, ['*']);
    Http::fake(['gowa.test/*' => Http::response(['code' => 'SUCCESS'])]);
    config(['services.gowa.url' => 'http://gowa.test']);
    CompanySetting::setSettings(['whatsapp_enabled' => 'YES', 'whatsapp_default_country_code' => '91'], $this->companyId);

    $this->customer->update(['phone' => '9876543210']);
    $agreement = Agreement::factory()->create(['customer_id' => $this->customer->id]);

    postJson("api/v1/agreements/{$agreement->id}/send")->assertOk()->assertJsonPath('data.status', 'SENT');

    Mail::assertNothingSent();
    Http::assertSent(fn ($request) => str_contains($request->url(), 'gowa.test')
        && str_contains((string) $request->body(), $agreement->unique_hash)
        && str_contains((string) $request->body(), $agreement->title)
        && ! str_contains((string) $request->body(), '{company}')
        && ! str_contains((string) $request->body(), ':company'));
});

test('a customer with only a phone number who cannot be reached on WhatsApp gets a clear refusal', function () {
    Mail::fake();
    Sanctum::actingAs($this->user, ['*']);

    $customer = Customer::factory()->create(['email' => null, 'phone' => '9876543210']);
    $agreement = Agreement::factory()->create(['customer_id' => $customer->id]);

    postJson("api/v1/agreements/{$agreement->id}/send")->assertJsonValidationErrors('to');

    expect($agreement->fresh()->status)->toBe(Agreement::STATUS_DRAFT);
    Mail::assertNothingSent();
});

test('the send can go to another address with its own message', function () {
    Mail::fake();
    Sanctum::actingAs($this->user, ['*']);
    $agreement = Agreement::factory()->create(['customer_id' => $this->customer->id]);

    postJson("api/v1/agreements/{$agreement->id}/send", ['to' => 'legal@example.test', 'subject' => 'Please sign', 'body' => 'Hello'])->assertOk();

    Mail::assertSent(SendAgreementMail::class, fn ($mail) => $mail->hasTo('legal@example.test') && $mail->data['subject'] === 'Please sign');
    postJson("api/v1/agreements/{$agreement->id}/send", ['to' => 'not-an-address'])->assertJsonValidationErrors('to');
});

test('a customer with no address, or an agreement already sent, sends nothing', function () {
    Mail::fake();
    Sanctum::actingAs($this->user, ['*']);
    $noEmail = Customer::factory()->create(['email' => null]);
    $draft = Agreement::factory()->create(['customer_id' => $noEmail->id]);

    postJson("api/v1/agreements/{$draft->id}/send")->assertJsonValidationErrors('to');
    expect($draft->fresh()->status)->toBe(Agreement::STATUS_DRAFT);

    postJson('api/v1/agreements/'.sentAgreement($this->customer)->id.'/send')->assertJsonValidationErrors('id');

    Mail::assertNothingSent();
});

test('sending needs the send ability', function () {
    Mail::fake();
    $member = User::factory()->create(['role' => 'user']);
    $member->companies()->attach($this->companyId);
    BouncerFacade::scope()->to($this->companyId);
    BouncerFacade::allow($member)->to(['view-agreement', 'edit-agreement'], Agreement::class);
    BouncerFacade::refresh();
    Sanctum::actingAs($member, ['*']);
    $agreement = Agreement::factory()->create(['customer_id' => $this->customer->id]);

    postJson("api/v1/agreements/{$agreement->id}/send")->assertForbidden();
    Mail::assertNothingSent();
});

test('a draft has no public page, and a draft agreement shows no public link', function () {
    Sanctum::actingAs($this->user, ['*']);
    $draft = Agreement::factory()->create(['customer_id' => $this->customer->id]);

    get(publicUrl($draft))->assertNotFound();
    get(publicUrl($draft, 'pdf'))->assertNotFound();
    post(publicUrl($draft, 'sign'), ['signed_name' => 'X Y', 'consent' => 1, 'code' => '123456', 'signature' => validSignature()])->assertNotFound();

    $this->getJson("api/v1/agreements/{$draft->id}")->assertJsonMissingPath('data.public_url');
});

test('opening the page marks it viewed and shows the filled-in text, escaped', function () {
    $customer = Customer::factory()->create(['name' => 'Acme <b>Bold</b> & Co']);
    $agreement = sentAgreement($customer, ['title' => 'Retainer <script>x</script>']);

    get(publicUrl($agreement))
        ->assertOk()
        ->assertSee('Acme')
        ->assertDontSee('<script>x</script>', false)
        ->assertDontSee('{CUSTOMER_NAME}', false)
        ->assertHeader('X-Frame-Options', 'DENY');

    expect($agreement->fresh()->status)->toBe(Agreement::STATUS_VIEWED)
        ->and($agreement->fresh()->viewed_at)->not->toBeNull();
});

test('an unknown link is a 404', function () {
    get('customer/agreements/view/not-a-real-hash')->assertNotFound();
});

test('the customer signs with a typed name and the text is kept', function () {
    Event::fake([AgreementAnswered::class]);
    $agreement = sentAgreement($this->customer);

    signWithCode($agreement, ['signed_name' => '  Jane Doe '], ['REMOTE_ADDR' => '203.0.113.7'])
        ->assertRedirect(route('agreement.public', ['agreement' => $agreement->unique_hash]));

    $signed = $agreement->fresh();

    expect($signed->status)->toBe(Agreement::STATUS_SIGNED)
        ->and($signed->signed_name)->toBe('Jane Doe')
        ->and($signed->signed_at)->not->toBeNull()
        ->and($signed->signed_body)->toContain('Client Co');

    Event::assertDispatched(AgreementAnswered::class, fn ($e) => $e->agreementId === $agreement->id && $e->status === 'SIGNED');

    get(publicUrl($agreement))->assertOk()->assertSee('Jane Doe')->assertDontSee('Sign agreement');
});

test('signing needs a name and the consent box', function (array $input, string $field) {
    $agreement = sentAgreement($this->customer);

    post(publicUrl($agreement, 'sign'), $input + ['code' => '123456', 'signature' => validSignature()])->assertSessionHasErrors($field);

    expect($agreement->fresh()->status)->toBe(Agreement::STATUS_SENT);
})->with([
    'no name' => [['signed_name' => '', 'consent' => 1], 'signed_name'],
    'one letter' => [['signed_name' => 'J', 'consent' => 1], 'signed_name'],
    'no consent' => [['signed_name' => 'Jane Doe'], 'consent'],
]);

test('a signed agreement cannot be signed or declined again', function () {
    $agreement = sentAgreement($this->customer, ['status' => Agreement::STATUS_SIGNED, 'signed_name' => 'First', 'signed_body' => '<p>kept</p>']);

    post(publicUrl($agreement, 'sign'), ['signed_name' => 'Second Person', 'consent' => 1, 'code' => '123456', 'signature' => validSignature()])->assertSessionHasErrors('agreement');
    post(publicUrl($agreement, 'decline'))->assertSessionHasErrors('agreement');

    expect($agreement->fresh()->signed_name)->toBe('First')
        ->and($agreement->fresh()->status)->toBe(Agreement::STATUS_SIGNED);
});

test('an agreement past its end date cannot be signed even before the sweep runs', function () {
    $agreement = sentAgreement($this->customer, ['end_date' => now()->subDay()->toDateString()]);

    get(publicUrl($agreement))->assertOk()->assertDontSee('Sign agreement');
    post(publicUrl($agreement, 'sign'), ['signed_name' => 'Jane Doe', 'consent' => 1, 'code' => '123456', 'signature' => validSignature()])->assertSessionHasErrors('agreement');

    expect($agreement->fresh()->status)->not->toBe(Agreement::STATUS_SIGNED);
});

test('the customer can decline', function () {
    Event::fake([AgreementAnswered::class]);
    $agreement = sentAgreement($this->customer);

    post(publicUrl($agreement, 'decline'))->assertRedirect();

    expect($agreement->fresh()->status)->toBe(Agreement::STATUS_DECLINED);
    Event::assertDispatched(AgreementAnswered::class, fn ($e) => $e->status === 'DECLINED');
});

test('the pdf is served for a sent agreement', function () {
    $agreement = sentAgreement($this->customer);

    $response = get(publicUrl($agreement, 'pdf'))->assertOk();

    expect($response->headers->get('content-type'))->toContain('pdf');
});

test('staff are told when a customer signs or declines', function () {
    Notification::fake();
    $signed = sentAgreement($this->customer);
    $declined = sentAgreement($this->customer);

    signWithCode($signed);
    post(publicUrl($declined, 'decline'));

    $notices = fn (string $type) => Notification::sent($this->user, AppNotification::class)
        ->filter(fn ($notification) => $notification->message->type === $type);

    expect($notices('agreement_signed'))->toHaveCount(1)
        ->and($notices('agreement_signed')->first()->message->params)->toBe(['customer' => 'Client Co', 'number' => $signed->agreement_number])
        ->and($notices('agreement_declined'))->toHaveCount(1);
});

test('building the mail writes it to the email log', function () {
    $agreement = Agreement::factory()->create(['customer_id' => $this->customer->id]);

    (new SendAgreementMail([
        'from' => 'from@example.test', 'to' => 'client@example.test', 'subject' => 'Subject', 'body' => 'Body',
        'url' => 'https://example.test/x', 'company_name' => 'Acme', 'logo' => null,
    ], $agreement->id))->build();

    expect(EmailLog::where('mailable_id', $agreement->id)->where('subject', 'Subject')->exists())->toBeTrue();
});

test('with a portal host the link points there, the host serves the page, and the app host hands customers over', function () {
    config(['invoiceshelf.customer_portal.url' => 'https://clients.example.test']);
    $agreement = sentAgreement($this->customer);

    expect(AgreementDelivery::publicUrl($agreement))->toStartWith('https://clients.example.test/customer/agreements/view/');

    get('https://clients.example.test/'.publicUrl($agreement))->assertOk();
    get('https://clients.example.test/'.publicUrl($agreement, 'pdf'))->assertOk();
    get('https://app.example.test/'.publicUrl($agreement))
        ->assertStatus(301)
        ->assertRedirect('https://clients.example.test/'.publicUrl($agreement));
});

test('the page and the pdf use the document layout: header, the text with its table, and signature lines', function () {
    $this->artisan('agreements:install-templates', ['--company' => $this->companyId])->assertSuccessful();
    $template = AgreementTemplate::where('name', 'Full Work Template')->firstOrFail();
    $agreement = sentAgreement($this->customer, ['body' => $template->body, 'title' => 'Grocery app', 'value' => 650000]);

    get(publicUrl($agreement))
        ->assertOk()
        ->assertSee('class="agr-title"', false)
        ->assertSee('Client Co')
        ->assertSee('Prepared by')
        ->assertSee('Payment Schedule')
        ->assertSee('<table>', false)
        ->assertSee('<blockquote>', false)
        ->assertSee('Client’s signature and date', false)
        ->assertDontSee('{COMPANY_NAME}', false);

    expect(get(publicUrl($agreement, 'pdf'))->assertOk()->headers->get('content-type'))->toContain('pdf');

    signWithCode($agreement);

    get(publicUrl($agreement))->assertSee('class="signed"', false)->assertSee('Jane Doe');
});

test('an agreement page setup keeps the paper but adds a margin', function () {
    config(['pdf.page.margin_top' => '0', 'pdf.page.margin_left' => '0']);

    $page = PdfPageSetup::fromConfig()->withUniformMargin('18mm');

    expect($page->marginTop)->toBe('18mm')->and($page->marginRight)->toBe('18mm')
        ->and($page->marginBottom)->toBe('18mm')->and($page->marginLeft)->toBe('18mm');
});

test('the drawn signature is kept and shown on the page, the pdf and the staff view', function () {
    $agreement = sentAgreement($this->customer);

    signWithCode($agreement)->assertSessionHasNoErrors();

    $image = $agreement->fresh()->signature_image;

    get(publicUrl($agreement))->assertOk()->assertSee('class="signature stamped"', false)->assertSee($image, false);
    get(publicUrl($agreement, 'pdf'))->assertOk();

    Sanctum::actingAs($this->user, ['*']);
    $this->getJson("api/v1/agreements/{$agreement->id}")->assertOk()->assertJsonPath('data.signature_image', $image);
    $this->getJson('api/v1/agreements')->assertOk()->assertJsonMissingPath('data.0.signature_image');
});

test('the date and time of signing, in the company time zone, are written into the signature and shown', function () {
    CompanySetting::setSettings(['time_zone' => 'Asia/Kolkata', 'carbon_date_format' => 'd M Y'], $this->companyId);
    $this->travelTo('2026-06-01 20:15:30');
    $agreement = sentAgreement($this->customer);

    signWithCode($agreement)->assertSessionHasNoErrors();

    $label = '02 Jun 2026 01:45:30 (GMT+05:30)';
    $signed = $agreement->fresh();
    $png = base64_decode(Str::after($signed->signature_image, 'base64,'));

    // The drawing keeps its 720x240 and the time goes in a strip below it.
    expect(array_slice(getimagesizefromstring($png), 0, 3))->toBe([720, 300, IMAGETYPE_PNG])
        ->and($signed->signature_image)->toBe(app(SignatureStamp::class)->stamp(validSignature(), $label))
        ->and($signed->signature_image)->not->toBe(app(SignatureStamp::class)->stamp(validSignature(), '02 Jun 2026 01:45:31 (GMT+05:30)'));

    get(publicUrl($agreement))->assertOk()->assertSee($label);

    Sanctum::actingAs($this->user, ['*']);
    $this->getJson("api/v1/agreements/{$agreement->id}")->assertJsonPath('data.signed_at_label', $label);
});

test('the page offers to sign in full screen only while it can be signed', function () {
    $agreement = sentAgreement($this->customer);

    get(publicUrl($agreement))->assertOk()->assertSee('id="signature-dialog"', false)->assertSee('Sign in full screen');

    signWithCode($agreement)->assertSessionHasNoErrors();

    get(publicUrl($agreement))->assertOk()->assertDontSee('id="signature-dialog"', false);
});

test('signing needs a drawn signature that is really a small png', function (?string $signature) {
    $agreement = sentAgreement($this->customer);

    signWithCode($agreement, ['signature' => $signature])->assertSessionHasErrors('signature');

    expect($agreement->fresh()->status)->toBe(Agreement::STATUS_SENT)->and($agreement->fresh()->signature_image)->toBeNull();
})->with([
    'none' => [null],
    'empty' => [''],
    'an svg that could carry a script' => ['data:image/svg+xml;base64,PHN2ZyBvbmxvYWQ9ImFsZXJ0KDEpIi8+'],
    'a png label on something else' => ['data:image/png;base64,'.base64_encode('<script>alert(1)</script>')],
    'markup in the data' => ['data:image/png;base64,AAAA" onerror="x'],
    'a web address' => ['https://example.test/signature.png'],
]);

test('the company side of the signature line is the authorised signatory, named under the stamp', function () {
    $agreement = sentAgreement($this->customer);
    $company = $agreement->company;
    // Whoever made the agreement signs for the company; the owner when no one is recorded.
    $signatory = $agreement->creator?->name ?? $company->owner->name;

    get(publicUrl($agreement))->assertOk()->assertSee("{$company->name} Authorised Signatory", false)
        ->assertSee($signatory, false)
        ->assertDontSee("{$company->name}’s signature", false);

    $pdf = get(publicUrl($agreement, 'pdf'));
    $pdf->assertOk();

    Sanctum::actingAs($this->user, ['*']);
    $this->getJson("api/v1/agreements/{$agreement->id}")->assertOk()->assertJsonPath('data.company_signatory', $signatory);
});

/** A company whose Company Info is filled in, the way a letterhead needs it. */
function fillCompanyInfo(int $companyId): Company
{
    $company = Company::findOrFail($companyId);
    $company->update(['name' => 'Dotworld Technologies', 'tax_id' => '32ABCDE1234F1Z5']);
    $company->address()->updateOrCreate([], [
        'address_street_1' => '4th Floor, Hilite Tower',
        'address_street_2' => null,
        'city' => 'Kozhikode',
        'state' => 'Kerala',
        'zip' => '673014',
        'phone' => '+91 495 123 4567',
        'country_id' => Country::where('code', 'IN')->value('id'),
    ]);

    return $company->fresh();
}

test('an agreement is on the company letterhead, for the customer and for staff', function () {
    $company = fillCompanyInfo($this->companyId);
    $agreement = sentAgreement($this->customer);

    $lines = [
        '4th Floor, Hilite Tower',
        'Kozhikode, Kerala 673014, India',
        '+91 495 123 4567',
        'GSTIN: 32ABCDE1234F1Z5',
    ];

    expect(Letterhead::lines($company))->toBe($lines);

    get(publicUrl($agreement))->assertOk()->assertSee('class="agr-letterhead"', false)->assertSeeInOrder(['Dotworld Technologies', ...$lines]);

    Sanctum::actingAs($this->user, ['*']);
    $this->getJson("api/v1/agreements/{$agreement->id}")->assertOk()->assertJsonPath('data.letterhead', $lines);
    $this->getJson('api/v1/agreements')->assertOk()->assertJsonMissingPath('data.0.letterhead');
});

test('a letterhead leaves out what the company has not filled in', function () {
    $company = Company::findOrFail($this->companyId);
    $company->update(['tax_id' => null, 'vat_id' => null]);
    $company->address()->delete();

    expect(Letterhead::lines($company->fresh()))->toBe([]);

    get(publicUrl(sentAgreement($this->customer), 'pdf'))->assertOk();
});

test('the letterhead, the agreement number and the page number are on every page of the pdf', function () {
    fillCompanyInfo($this->companyId);
    config(['pdf.driver' => 'dompdf', 'dompdf.options.compress' => false]);
    $agreement = sentAgreement($this->customer, ['body' => str_repeat('<p>One more clause of the agreement.</p>', 90)]);

    $canvas = null;
    $this->app->resolving('dompdf.wrapper', function ($wrapper) use (&$canvas) {
        $canvas = $wrapper;
    });

    get(publicUrl($agreement, 'pdf'))->assertOk();

    $pages = $canvas->getDomPDF()->getCanvas()->get_page_count();
    $cpdf = $canvas->getDomPDF()->getCanvas()->get_cpdf();
    // Text is written as UTF-16, one string per run.
    $drawn = fn (string $text): int => collect($cpdf->objects)
        ->sum(fn (array $object): int => substr_count((string) ($object['c'] ?? ''), mb_convert_encoding($text, 'UTF-16BE')));

    expect($pages)->toBeGreaterThan(1)
        ->and($drawn('Dotworld'))->toBeGreaterThanOrEqual($pages)
        ->and($drawn($agreement->agreement_number))->toBeGreaterThanOrEqual($pages);

    foreach (range(1, $pages) as $page) {
        expect($drawn("Page {$page} of {$pages}"))->toBe(1);
    }
});

test('gotenberg gets the letterhead and page numbers as its own header and footer', function () {
    fillCompanyInfo($this->companyId);
    config(['pdf.driver' => 'gotenberg', 'pdf.connections.gotenberg.host' => 'http://gotenberg.example.com:3000']);
    $agreement = sentAgreement($this->customer);

    View::share([
        'agreement' => $agreement,
        'company' => $agreement->company,
        'letterhead' => Letterhead::lines($agreement->company),
        'logoSrc' => null,
        'pageLabel' => 'Page {page} of {total}',
        'body' => '',
        't' => fn (string $key): string => $key,
    ]);

    $body = (string) (new GotenbergPdfDriver)->buildRequest('app.pdf.agreement.agreement')->getBody();

    expect($body)->toContain('header.html')->toContain('GSTIN: 32ABCDE1234F1Z5')
        ->toContain('Page <span class="pageNumber"></span> of <span class="totalPages"></span>')
        // The fixed copies are dompdf's; Chromium would print them over the text.
        ->not->toContain('class="page-header"');
});

test('the closing words are kept with the signatures, whatever the text ends with', function (string $body, string $text, string $closing) {
    expect(AgreementClosing::split($body))->toBe([$text, $closing]);
})->with([
    'a last section' => ['<h2>Terms</h2><p>One</p><h2>Acceptance</h2><p>Agréé – ₹5 &amp; more</p>', '<h2>Terms</h2><p>One</p>', '<h2>Acceptance</h2><p>Agréé – ₹5 &amp; more</p>'],
    'a long section' => fn () => ['<h2>Terms</h2><p>'.str_repeat('a', 1000).'</p><p>End</p>', '<h2>Terms</h2><p>'.str_repeat('a', 1000).'</p>', '<p>End</p>'],
    'a long numbered list' => fn () => ['<ol><li>'.str_repeat('a', 1000).'</li><li>Two</li></ol>', '<ol><li>'.str_repeat('a', 1000).'</li></ol>', '<ol start="2"><li>Two</li></ol>'],
    'a table' => ['<h2>Fees</h2><table><tr><td>1</td></tr></table>', '<h2>Fees</h2><table><tr><td>1</td></tr></table>', ''],
    'nothing' => ['', '', ''],
]);
