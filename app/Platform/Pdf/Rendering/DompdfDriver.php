<?php

namespace App\Platform\Pdf\Rendering;

use Barryvdh\DomPDF\PDF;
use Dompdf\Canvas;
use Dompdf\FontMetrics;
use Illuminate\Support\Facades\App;

/**
 * The dompdf half of {@see PdfDriver}.
 *
 * Previously the factory returned `dompdf.wrapper` straight from the container,
 * which left no place to apply anything InvoiceShelf decides — paper size and
 * orientation were whatever `config/dompdf.php` baked in, and margins were
 * dompdf's own stylesheet default. This class is that place.
 */
class DompdfDriver implements PdfDriver
{
    /** Points: the size of a page number, and its distance from the foot of the paper. */
    private const PAGE_NUMBER_SIZE = 7.5;

    private const PAGE_NUMBER_BOTTOM = 50.0;

    /**
     * The `$attachment` argument is accepted and ignored: dompdf cannot build
     * the PDF/A-3 container a hybrid e-invoice needs. Nothing passes one
     * either, since PdfCapabilities reports no Factur-X support for dompdf.
     */
    public function loadView(
        string $template,
        array $metadata = [],
        ?PdfPageSetup $page = null,
        ?FacturXAttachment $attachment = null,
    ): ResponseStream {
        $page ??= PdfPageSetup::fromConfig();

        $html = $this->withPageMargins(view($template)->render(), $page);
        $html = $this->withDocumentTitle($html, $metadata['Title'] ?? null);
        $html = $this->withCharset($html);

        $pdf = $this->wrapper();
        $pdf->setPaper($page->dompdfPaper(), $page->orientation);
        $pdf->loadHTML($html);

        if ($metadata !== []) {
            $pdf->addInfo($metadata);
        }

        if ($page->pageNumbers !== null) {
            $this->drawPageNumbers($pdf, $page);
        }

        return new DompdfResponse($pdf);
    }

    /**
     * "Page 2 of 5" in the bottom margin, flush with the right one.
     *
     * The bundled font covers Latin, Greek and Cyrillic, and text drawn on the
     * canvas gets no fallback font, so a label in any other script is printed
     * as the bare numbers.
     */
    private function drawPageNumbers(PDF $pdf, PdfPageSetup $page): void
    {
        $label = preg_match('/^[\p{Latin}\p{Greek}\p{Cyrillic}\p{Common}]*$/u', $page->pageNumbers) === 1
            ? $page->pageNumbers
            : '{page} / {total}';

        $pdf->render();

        $pdf->getDomPDF()->getCanvas()->page_script(
            function (int $number, int $total, Canvas $canvas, FontMetrics $metrics) use ($label, $page): void {
                $text = strtr($label, ['{page}' => (string) $number, '{total}' => (string) $total]);
                $font = $metrics->getFont('NotoSans') ?? $metrics->getFont('DejaVu Sans');
                $right = $canvas->get_width() - PdfPageSetup::toPoints($page->marginRight);

                $canvas->text(
                    $right - $metrics->getTextWidth($text, $font, self::PAGE_NUMBER_SIZE),
                    $canvas->get_height() - self::PAGE_NUMBER_BOTTOM,
                    $text,
                    $font,
                    self::PAGE_NUMBER_SIZE,
                    [0.42, 0.45, 0.5],
                );
            }
        );
    }

    /**
     * dompdf exposes no margin API — the page box comes from an `@page` rule, so
     * CSS is the only lever (see PdfPageSetup::marginCss).
     *
     * Injected at the top of <head> rather than the bottom so a template that
     * declares its own `@page` still wins, later rules of equal specificity
     * taking precedence. Prepending is the fallback for markup with no <head>,
     * which dompdf tolerates.
     */
    private function withPageMargins(string $html, PdfPageSetup $page): string
    {
        $style = '<style>@page { margin: '.$page->marginCss().'; }</style>';

        $injected = preg_replace('/(<head\b[^>]*>)/i', '$1'.$style, $html, 1, $count);

        return $count ? $injected : $style.$html;
    }

    /**
     * dompdf reads a string as ISO-8859-1 unless the markup says otherwise, so a
     * template with no charset declaration turns every multi-byte character into
     * one "?" per byte: "₹" printed as "???". The invoice templates declare
     * UTF-8 themselves; the report layout and custom templates may not.
     *
     * Added at the top of <head> only when the template has no declaration of
     * its own, which then keeps whatever it chose.
     */
    private function withCharset(string $html): string
    {
        if (preg_match('/<meta\b[^>]*charset\s*=/i', $html) === 1) {
            return $html;
        }

        $meta = '<meta http-equiv="Content-Type" content="text/html; charset=utf-8">';

        $injected = preg_replace('/(<head\b[^>]*>)/i', '$1'.$meta, $html, 1, $count);

        return $count ? $injected : $meta.$html;
    }

    /**
     * dompdf reads the document Title from the <title> element during render(),
     * which happens after any addInfo() call, so metadata set through the API is
     * silently overwritten by whatever the template happened to put there. The
     * only way to make the two drivers agree on the title is to write it into
     * the markup.
     */
    private function withDocumentTitle(string $html, ?string $title): string
    {
        if ($title === null || $title === '') {
            return $html;
        }

        $escaped = htmlspecialchars($title, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $replaced = preg_replace(
            '#<title\b[^>]*>.*?</title>#is',
            "<title>{$escaped}</title>",
            $html,
            1,
            $count
        );

        if ($count) {
            return $replaced;
        }

        // No <title> to replace, so add one. dompdf only looks inside <head>.
        $injected = preg_replace('/(<head\b[^>]*>)/i', "$1<title>{$escaped}</title>", $html, 1, $count);

        return $count ? $injected : $html;
    }

    protected function wrapper(): PDF
    {
        return App::make('dompdf.wrapper');
    }
}
