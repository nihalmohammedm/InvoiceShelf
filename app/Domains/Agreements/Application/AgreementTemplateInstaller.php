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
        'Full Work Template' => 'full-work.html',
        'Logo Design (Logo Only)' => 'logo-design.html',
        'Brand Identity Design (Full Brand)' => 'brand-identity.html',
        'Event Identity Design' => 'event-identity.html',
        'Multiple Deliverables Design' => 'multiple-deliverables.html',
        'Website Development' => 'website-development.html',
        'Content Collaboration (Barter)' => 'content-collaboration-barter.html',
        'Content Collaboration (Paid)' => 'content-collaboration-paid.html',
        'Content Collaboration (Barter + Payment)' => 'content-collaboration-barter-paid.html',
    ];

    /**
     * Names a starter template went by before, so a company that installed it
     * under the old name gets its copy renamed rather than a second one.
     *
     * @var array<string, string>
     */
    private const RENAMED = [
        'Design services agreement' => 'Full Work Template',
    ];

    /**
     * @return int how many templates were added
     */
    public function install(int $companyId, ?int $creatorId = null): int
    {
        $added = 0;

        foreach (self::RENAMED as $old => $new) {
            $hasNew = AgreementTemplate::query()->where('company_id', $companyId)->where('name', $new)->exists();

            if (! $hasNew) {
                AgreementTemplate::query()->where('company_id', $companyId)->where('name', $old)->update(['name' => $new]);
            }
        }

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
