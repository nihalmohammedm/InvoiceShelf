<?php

namespace App\Domains\Agreements\Application;

use App\Domains\Agreements\Models\AgreementTemplate;
use App\Platform\Pdf\Rendering\PdfHtmlSanitizer;

/**
 * The agreement templates that ship with the app, written into a company on
 * request. A company keeps its own copy, so editing it never changes the
 * shipped text, and one it already has by name is not added again.
 */
class AgreementTemplateInstaller
{
    /**
     * Template name => file under resources/agreement-templates.
     *
     * @var array<string, string>
     */
    public const STARTERS = [
        'Design services agreement' => 'design-services.html',
    ];

    /**
     * @return int how many templates were added
     */
    public function install(int $companyId, ?int $creatorId = null): int
    {
        $added = 0;

        foreach (self::STARTERS as $name => $file) {
            $exists = AgreementTemplate::query()
                ->where('company_id', $companyId)
                ->where('name', $name)
                ->exists();

            if ($exists) {
                continue;
            }

            AgreementTemplate::query()->create([
                'company_id' => $companyId,
                'creator_id' => $creatorId,
                'name' => $name,
                'body' => PdfHtmlSanitizer::sanitize((string) file_get_contents(resource_path('agreement-templates/'.$file))),
            ]);

            $added++;
        }

        return $added;
    }
}
