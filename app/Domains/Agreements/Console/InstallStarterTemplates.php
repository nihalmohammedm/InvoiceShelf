<?php

namespace App\Domains\Agreements\Console;

use App\Domains\Accounts\Models\Company;
use App\Domains\Agreements\Application\AgreementTemplateInstaller;
use Illuminate\Console\Command;

/**
 * Adds the starter agreement templates that ship with the app to a company,
 * or to every company. A template a company already has by that name is left
 * as it is, so running this again never overwrites someone's edits.
 */
class InstallStarterTemplates extends Command
{
    protected $signature = 'agreements:install-templates {--company= : Only this company id}';

    protected $description = 'Add the starter agreement templates to companies that do not have them yet.';

    public function handle(AgreementTemplateInstaller $installer): int
    {
        $companies = Company::query()
            ->when($this->option('company'), fn ($query, $id) => $query->whereKey($id))
            ->get();

        foreach ($companies as $company) {
            $added = $installer->install((int) $company->id);

            $this->info("Company {$company->id}: added {$added} template(s).");
        }

        return self::SUCCESS;
    }
}
