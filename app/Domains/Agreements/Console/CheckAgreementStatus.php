<?php

namespace App\Domains\Agreements\Console;

use App\Domains\Agreements\Application\AgreementService;
use Illuminate\Console\Command;

/**
 * Daily sweep that marks agreements as expired once their end date has passed.
 */
class CheckAgreementStatus extends Command
{
    protected $signature = 'check:agreements:status';

    protected $description = 'Expire agreements whose end date has passed.';

    public function handle(AgreementService $agreements): int
    {
        $this->info('Expired '.$agreements->expireLapsed().' agreements.');

        return self::SUCCESS;
    }
}
