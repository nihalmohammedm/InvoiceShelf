<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Estimates are called quotations in the interface. Two kinds of text were
 * copied into the database from the app's own wording and have to follow: the
 * default estimate email, and the agreement templates. Only the app's exact
 * sentences are replaced; an email a company wrote itself stays as it is, and
 * so do the agreements already made.
 */
return new class extends Migration
{
    private const MAIL_BODY = 'You have received a new %s from <b>{COMPANY_NAME}</b>.</br> Please download using the button below:';

    private const TEMPLATE_PHRASES = [
        '<strong>Estimate number</strong>' => '<strong>Quotation number</strong>',
        'taken from the estimate named above' => 'taken from the quotation named above',
        'scope of work and the estimate.' => 'scope of work and the quotation.',
    ];

    public function up(): void
    {
        $this->reword('estimate', 'quotation', self::TEMPLATE_PHRASES);
    }

    public function down(): void
    {
        $this->reword('quotation', 'estimate', array_flip(self::TEMPLATE_PHRASES));
    }

    /**
     * @param  array<string, string>  $phrases
     */
    private function reword(string $from, string $to, array $phrases): void
    {
        DB::table('company_settings')
            ->where('option', 'estimate_mail_body')
            ->where('value', sprintf(self::MAIL_BODY, $from))
            ->update(['value' => sprintf(self::MAIL_BODY, $to)]);

        DB::table('agreement_templates')->select(['id', 'body'])->orderBy('id')->each(function (object $template) use ($phrases): void {
            $body = strtr($template->body, $phrases);

            if ($body !== $template->body) {
                DB::table('agreement_templates')->where('id', $template->id)->update(['body' => $body]);
            }
        });
    }
};
