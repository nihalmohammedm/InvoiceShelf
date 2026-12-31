<?php

namespace App\Domains\Agreements\Application;

use App\Domains\Accounts\Models\CompanySetting;
use App\Domains\Agreements\Models\Agreement;
use App\Domains\Projects\Models\ProjectMilestone;
use App\Domains\Sales\Models\Estimate;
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
        '{ESTIMATE_NUMBER}',
        '{ESTIMATE_ITEMS}',
        '{MILESTONES}',
        '{DURATION}',
        '{COMPLETION_DATE}',
    ];

    public function __construct(
        private readonly AgreementTimeline $timeline,
    ) {}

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

        return PdfHtmlSanitizer::sanitize(strtr($body, [...$escaped, ...$this->work($agreement)]));
    }

    /**
     * The text with only the placeholders about the work replaced: the
     * estimate, the stages and the time they take.
     */
    public function fillWork(string $body, Agreement $agreement): string
    {
        return PdfHtmlSanitizer::sanitize(strtr($body, $this->work($agreement)));
    }

    /**
     * @return array<string, string> escaped, ready to put in the text
     */
    private function work(Agreement $agreement): array
    {
        $estimate = $this->timeline->estimate($agreement);
        $days = $this->timeline->durationDays($agreement);

        $items = $estimate ? $this->estimateItems($estimate) : '';
        $milestones = $this->milestones($agreement);

        return [
            '{ESTIMATE_NUMBER}' => e((string) $estimate?->estimate_number),
            '{DURATION}' => $days === null ? '' : e($this->duration($days)),
            '{COMPLETION_DATE}' => e($this->date($this->timeline->completionDate($agreement), $agreement->company_id)),
            // A list or a table cannot sit inside a paragraph, so one that
            // holds nothing else is replaced along with the placeholder.
            '<p>{ESTIMATE_ITEMS}</p>' => $items,
            '{ESTIMATE_ITEMS}' => $items,
            '<p>{MILESTONES}</p>' => $milestones,
            '{MILESTONES}' => $milestones,
        ];
    }

    /**
     * The estimate's lines as a list, without prices, under their own section
     * headings.
     */
    private function estimateItems(Estimate $estimate): string
    {
        $html = '';
        $open = false;

        foreach ($estimate->items->sortBy('id') as $item) {
            if (filled($item->section_heading)) {
                $html .= ($open ? '</ul>' : '').'<h3>'.e($item->section_heading).'</h3>';
                $open = false;
            }

            $html .= $open ? '' : '<ul>';
            $open = true;

            $quantity = $item->quantity > 1 ? ' × '.(float) $item->quantity : '';
            $description = filled($item->description) ? '<br>'.nl2br(e($item->description)) : '';
            $html .= '<li><strong>'.e($item->name).'</strong>'.$quantity.$description.'</li>';
        }

        return $html.($open ? '</ul>' : '');
    }

    /**
     * The project's stages as a table, with the total time last.
     */
    private function milestones(Agreement $agreement): string
    {
        $milestones = $this->timeline->milestones($agreement);

        if ($milestones->isEmpty()) {
            return '';
        }

        $row = fn (string $tag, string $stage, string $time, string $description): string => "<tr><{$tag}><p>{$stage}</p></{$tag}><{$tag}><p>{$time}</p></{$tag}><{$tag}><p>{$description}</p></{$tag}></tr>";

        $rows = $milestones->map(fn (ProjectMilestone $milestone): string => $row(
            'td',
            '<strong>'.e($milestone->name).'</strong>',
            e($this->duration($milestone->duration_days)),
            nl2br(e((string) $milestone->description)),
        ));

        return '<table>'
            .$row('th', e(__('agreement_stage')), e(__('agreement_stage_time')), e(__('agreement_stage_description')))
            .$rows->implode('')
            .$row('td', '<strong>'.e(__('agreement_stage_total')).'</strong>', '<strong>'.e($this->duration((int) $milestones->sum('duration_days'))).'</strong>', '')
            .'</table>';
    }

    /**
     * Whole weeks are said in weeks, anything else in days.
     */
    private function duration(int $days): string
    {
        return $days % 7 === 0
            ? trans_choice('agreement_duration_weeks', intdiv($days, 7))
            : trans_choice('agreement_duration_days', $days);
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
