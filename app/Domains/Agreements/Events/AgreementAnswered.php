<?php

namespace App\Domains\Agreements\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * A customer signed or declined an agreement on its public page. The status
 * is the agreement's new one, SIGNED or DECLINED.
 */
class AgreementAnswered
{
    use Dispatchable;

    public function __construct(
        public readonly int $agreementId,
        public readonly int $companyId,
        public readonly string $status,
    ) {}
}
