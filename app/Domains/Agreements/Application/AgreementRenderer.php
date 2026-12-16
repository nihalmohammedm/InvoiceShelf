<?php

namespace App\Domains\Agreements\Application;

use App\Domains\Accounts\Models\CompanySetting;
use App\Domains\Agreements\Models\Agreement;
use App\Platform\Pdf\Rendering\PdfHtmlSanitizer;
use Illuminate\Support\Carbon;

/**
 * Turns an agreement's text into the document a person reads: the
 * placeholders are replaced with the agreement's own details, escaped so
 * nothing typed into a customer name can add markup.
 *
 * A signed agreement is never rendered again: it shows the text that was
 * signed.
 */
class AgreementRenderer
{
    /**
     * The placeholders an author may use, for the template editor's help.
     *
     * @var array<int, string>
     */
    public const PLACEHOLDERS = [
        '{AGREEMENT_NUMBER}',
        '{AGREEMENT_TITLE}',
        '{START_DATE}',
        '{END_DATE}',
        '{AGREEMENT_VALUE}',
        '{CUSTOMER_NAME}',
        '{CUSTOMER_COMPANY}',
        '{CUSTOMER_EMAIL}',
        '{COMPANY_NAME}',
        '{PROJECT_NAME}',
    ];

    /**
     * The text to show for the agreement.
     */
    public function render(Agreement $agreement): string
    {
        if ($agreement->signed_body !== null) {
            return $agreement->signed_body;
        }

        return $this->fill((string) $agreement->body, $agreement);
    }

    /**
     * The text with its placeholders replaced, cleaned for display.
     */
    public function fill(string $body, Agreement $agreement): string
    {
        $agreement->loadMissing(['customer', 'company', 'project', 'currency']);

        $values = [
            '{AGREEMENT_NUMBER}' => $agreement->agreement_number,
            '{AGREEMENT_TITLE}' => $agreement->title,
            '{START_DATE}' => $this->date($agreement->start_date, $agreement->company_id),
            '{END_DATE}' => $this->date($agreement->end_date, $agreement->company_id),
            '{AGREEMENT_VALUE}' => $this->value($agreement),
            '{CUSTOMER_NAME}' => $agreement->customer?->name,
            '{CUSTOMER_COMPANY}' => $agreement->customer?->company_name,
            '{CUSTOMER_EMAIL}' => $agreement->customer?->email,
            '{COMPANY_NAME}' => $agreement->company?->name,
            '{PROJECT_NAME}' => $agreement->project?->name,
        ];

        $escaped = array_map(fn (?string $value): string => e((string) $value), $values);

        return PdfHtmlSanitizer::sanitize(strtr($body, $escaped));
    }

    private function date(?Carbon $date, int $companyId): string
    {
        if ($date === null) {
            return '';
        }

        $format = CompanySetting::getSetting('carbon_date_format', $companyId) ?: 'Y-m-d';

        return $date->translatedFormat($format);
    }

    private function value(Agreement $agreement): string
    {
        if ($agreement->value === null) {
            return '';
        }

        $amount = number_format($agreement->value / 100, 2);

        return trim($amount.' '.($agreement->currency?->code ?? ''));
    }
}
