<?php

namespace App\Adapters\Accounts;

use App\Domains\Accounts\Contracts\CompanyLogoManager;
use App\Domains\Accounts\Models\Company;
use App\Support\Media\SafeFileName;

class MediaLibraryCompanyLogoManager implements CompanyLogoManager
{
    private const COLLECTION = 'logo';

    private const SIGNATURE_COLLECTION = 'signature';

    public function clear(Company $company): void
    {
        $company->clearMediaCollection(self::COLLECTION);
    }

    public function replaceBase64(Company $company, string $contents, string $fileName): void
    {
        $this->clear($company);
        $company->addMediaFromBase64($contents)
            ->usingFileName(SafeFileName::from($fileName))
            ->toMediaCollection(self::COLLECTION);
    }

    public function clearSignature(Company $company): void
    {
        $company->clearMediaCollection(self::SIGNATURE_COLLECTION);
    }

    public function replaceSignatureBase64(Company $company, string $contents, string $fileName): void
    {
        $this->clearSignature($company);
        $company->addMediaFromBase64($contents)
            ->usingFileName(SafeFileName::from($fileName))
            ->toMediaCollection(self::SIGNATURE_COLLECTION);
    }
}
