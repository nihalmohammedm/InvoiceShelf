<?php

namespace App\Support\Formatting;

use Illuminate\Support\Str;

/**
 * Renders the text of a "Terms & Conditions" block for the PDFs.
 *
 * Markdown is supported: **bold**, *italic*, ++underline++, ~~strike~~,
 * lists, links and line breaks. Raw HTML is dropped and unsafe links are
 * refused, so the text a customer record holds can never inject markup.
 */
class TermsMarkdown
{
    public static function render(?string $text): string
    {
        $text = trim((string) $text);

        if ($text === '') {
            return '';
        }

        $html = Str::markdown($text, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
            'renderer' => ['soft_break' => "<br>\n"],
        ]);

        // Underline has no Markdown syntax of its own; ++text++ is the usual convention.
        return preg_replace('/\+\+(?=\S)(.+?)(?<=\S)\+\+/s', '<u>$1</u>', $html) ?? $html;
    }
}
