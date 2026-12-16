<?php

use App\Domains\Agreements\AgreementsServiceProvider;
use App\Domains\Agreements\Models\Agreement;
use App\Domains\Agreements\Models\AgreementTemplate;
use App\Domains\Agreements\Policies\AgreementPolicy;
use App\Domains\Agreements\Policies\AgreementTemplatePolicy;
use App\Platform\Operations\Console\CatchUp;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

test('the agreements domain owns agreement authorization and its sweep', function () {
    expect(app()->getProviders(AgreementsServiceProvider::class))->toHaveCount(1)
        ->and(Gate::getPolicyFor(Agreement::class))->toBeInstanceOf(AgreementPolicy::class)
        ->and(Gate::getPolicyFor(AgreementTemplate::class))->toBeInstanceOf(AgreementTemplatePolicy::class)
        ->and(Gate::has('delete multiple agreements'))->toBeTrue()
        ->and(Artisan::all())->toHaveKey('check:agreements:status')
        ->and(CatchUp::SWEEPS)->toContain('check:agreements:status');
});

test('the agreements domain serves its routes behind the company middleware', function () {
    $routes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route): bool => preg_match('#^api/v1/agreement(?:s|-templates)(?:$|/)#', $route->uri()) === 1)
        ->keyBy(fn ($route): string => implode('|', $route->methods()).' '.$route->uri());

    expect($routes->keys()->sort()->values()->all())->toBe(collect([
        'DELETE api/v1/agreement-templates/{agreementTemplate}',
        'GET|HEAD api/v1/agreement-templates',
        'GET|HEAD api/v1/agreement-templates/{agreementTemplate}',
        'GET|HEAD api/v1/agreements',
        'GET|HEAD api/v1/agreements/{agreement}',
        'POST api/v1/agreement-templates',
        'POST api/v1/agreement-templates/install-starters',
        'POST api/v1/agreements',
        'POST api/v1/agreements/delete',
        'POST api/v1/agreements/{agreement}/send',
        'POST api/v1/agreements/{agreement}/terminate',
        'PUT|PATCH api/v1/agreement-templates/{agreementTemplate}',
        'PUT|PATCH api/v1/agreements/{agreement}',
    ])->sort()->values()->all());

    foreach ($routes as $route) {
        expect($route->getActionName())
            ->toStartWith('App\\Domains\\Agreements\\Http\\Controllers\\')
            ->and($route->gatherMiddleware())->toContain('auth:sanctum', 'company', 'bouncer');
    }
});

test('the customer-facing agreement pages sit outside the company middleware and carry the hash', function () {
    $routes = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route): bool => str_starts_with($route->uri(), 'customer/agreements/'));

    expect($routes->map(fn ($route) => implode('|', $route->methods()).' '.$route->uri())->sort()->values()->all())->toBe([
        'GET|HEAD customer/agreements/pdf/{agreement}',
        'GET|HEAD customer/agreements/view/{agreement}',
        'POST customer/agreements/code/{agreement}',
        'POST customer/agreements/decline/{agreement}',
        'POST customer/agreements/sign/{agreement}',
    ]);

    foreach ($routes as $route) {
        expect($route->gatherMiddleware())->not->toContain('auth:sanctum', 'company');
    }
});
