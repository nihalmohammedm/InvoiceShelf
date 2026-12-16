<?php

namespace App\Domains\Accounts\Contracts;

use App\Domains\Accounts\Models\Company;

interface CompanyLogoManager
{
    public function clear(Company $company): void;

    public function replaceBase64(Company $company, string $contents, string $fileName): void;

    /**
     * The signature the company prints on the documents it signs, kept apart from the logo.
     */
    public function clearSignature(Company $company): void;

    public function replaceSignatureBase64(Company $company, string $contents, string $fileName): void;
}
