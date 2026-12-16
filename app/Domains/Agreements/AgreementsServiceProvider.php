<?php

namespace App\Domains\Agreements;

use App\Domains\Agreements\Console\CheckAgreementStatus;
use App\Domains\Agreements\Console\InstallStarterTemplates;
use App\Domains\Agreements\Models\Agreement;
use App\Domains\Agreements\Models\AgreementTemplate;
use App\Domains\Agreements\Policies\AgreementPolicy;
use App\Domains\Agreements\Policies\AgreementTemplatePolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AgreementsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->commands([CheckAgreementStatus::class, InstallStarterTemplates::class]);

        Gate::policy(Agreement::class, AgreementPolicy::class);
        Gate::policy(AgreementTemplate::class, AgreementTemplatePolicy::class);
        Gate::define('delete multiple agreements', [AgreementPolicy::class, 'deleteMultiple']);
    }
}
