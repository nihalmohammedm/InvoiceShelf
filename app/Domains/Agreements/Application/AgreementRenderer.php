<?php

namespace App\Domains\Agreements\Application;

use App\Domains\Accounts\Models\CompanySetting;
use App\Domains\Agreements\Models\Agreement;
use App\Domains\Projects\Models\Project;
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
        '{RATES}',
        '{CONSUMABLES}',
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

        return PdfHtmlSanitizer::sanitize(strtr($this->withRates($body, $agreement), [...$escaped, ...$this->work($agreement)]));
    }

    /**
     * The text with only the placeholders about the work replaced: the
     * estimate, the stages and the time they take.
     */
    public function fillWork(string $body, Agreement $agreement): string
    {
        return PdfHtmlSanitizer::sanitize(strtr($this->withRates($body, $agreement), $this->work($agreement)));
    }

    /**
     * A text that does not say where the project's rates go gets them before
     * its terms, or at the end when it has none, so no agreement leaves them
     * out. Only a draft: what was sent is never added to.
     */
    private function withRates(string $body, Agreement $agreement): string
    {
        if (! $agreement->isDraft() || str_contains($body, '{RATES}') || $this->rates($agreement) === '') {
            return $body;
        }

        $placed = preg_replace('/<h2[^>]*>\s*(?:<[^>]+>\s*)*Terms\b/iu', '<p>{RATES}</p>$0', $body, 1, $count);

        return $count ? $placed : $body.'<p>{RATES}</p>';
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
        $rates = $this->rates($agreement);
        $consumables = $estimate ? $this->consumables($estimate) : '';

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
            '<p>{RATES}</p>' => $rates,
            '{RATES}' => $rates,
            // Like the lists above, a block that holds nothing else goes along
            // with its placeholder, and nothing is left behind when there are
            // no consumables.
            '<p>{CONSUMABLES}</p>' => $consumables,
            '{CONSUMABLES}' => $consumables,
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

        foreach ($estimate->items->sortBy('id')->reject(fn ($item) => $item->is_consumable) as $item) {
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
     * The estimate's consumables (a server, a domain and the like): costs billed
     * as they are and passed on, so they are not part of the work above. Empty
     * when the estimate has none.
     */
    private function consumables(Estimate $estimate): string
    {
        $items = $estimate->items->sortBy('id')->filter(fn ($item) => $item->is_consumable);

        if ($items->isEmpty()) {
            return '';
        }

        $currency = $estimate->customer?->currency;
        $money = fn (int $amount): string => e(trim(strip_tags(format_money_pdf($amount, $currency)).' '.($currency?->code ?? '')));
        $row = fn (string $tag, string $name, string $amount): string => "<tr><{$tag}><p>{$name}</p></{$tag}><{$tag}><p>{$amount}</p></{$tag}></tr>";

        return '<h2>'.e(__('agreement_consumables_heading')).'</h2>'
            .'<p>'.e(__('agreement_consumables_intro')).'</p>'
            .'<table>'
            .$row('th', e(__('agreement_consumables_item')), e(__('agreement_consumables_amount')))
            .$items->map(fn ($item): string => $row('td', '<strong>'.e($item->name).'</strong>', $money((int) $item->total)))->implode('')
            .$row('td', '<strong>'.e(__('agreement_stage_total')).'</strong>', '<strong>'.$money((int) $items->sum('total')).'</strong>')
            .'</table>';
    }

    /**
     * What the project charges besides its price: the hourly rate and the
     * minimum and daily hours when it is billed by the hour, and on any project
     * the price of weekend, rushed and out-of-scope work and of paying late.
     * Only what is filled in is listed.
     */
    private function rates(Agreement $agreement): string
    {
        $project = $agreement->project;

        if ($project === null) {
            return '';
        }

        $hourly = $project->billing_type === Project::BILLING_HOURLY;
        $perHour = fn (int $rate): string => __('agreement_rates_per_hour', [
            'amount' => trim(number_format($rate / 100, 2).' '.($project->currency?->code ?? $agreement->currency?->code ?? '')),
        ]);

        $hours = fn (float $count): string => trans_choice('agreement_rates_hours', $count, ['count' => $count]);

        $rows = array_filter([
            'hourly' => $hourly && $project->rate ? $perHour($project->rate) : null,
            'minimum' => $hourly && $project->minimum_hours ? $hours($project->minimum_hours) : null,
            'daily_limit' => $hourly && $project->daily_hour_limit ? $hours($project->daily_hour_limit) : null,
            'weekend' => $project->weekend_rate ? $perHour($project->weekend_rate) : null,
            'rush' => $project->rush_fee_percent ? '+'.$project->rush_fee_percent.'%' : null,
            'out_of_scope' => $project->out_of_scope_rate ? $perHour($project->out_of_scope_rate) : null,
            'late' => $project->late_fee_percent ? __('agreement_rates_per_month', ['percent' => $project->late_fee_percent]) : null,
        ]);

        if ($rows === []) {
            return '';
        }

        $row = fn (string $tag, string $item, string $rate, string $details): string => "<tr><{$tag}><p>{$item}</p></{$tag}><{$tag}><p>{$rate}</p></{$tag}><{$tag}><p>{$details}</p></{$tag}></tr>";

        $html = '<h2>'.e(__('agreement_rates_heading')).'</h2>'
            .(isset($rows['hourly']) ? '<p>'.e(__('agreement_rates_hourly_intro')).'</p>' : '')
            .'<table>'
            .$row('th', e(__('agreement_rates_item')), e(__('agreement_rates_rate')), e(__('agreement_rates_details')));

        foreach ($rows as $key => $rate) {
            $html .= $row('td', '<strong>'.e(__("agreement_rates_{$key}")).'</strong>', e($rate), e(__("agreement_rates_{$key}_details")));
        }

        return $html.'</table>';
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
