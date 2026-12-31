<?php

namespace App\Domains\Agreements\Application;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Splits an agreement's text in two for the PDF: everything up to the closing
 * words, and the closing words themselves. Those are printed in one block with
 * the signature lines, so nobody signs a page that says nothing else.
 */
class AgreementClosing
{
    /** Longest text, in characters, that is moved to the next page along with the signatures. */
    private const LONGEST = 900;

    /**
     * @param  string  $html  sanitized text, as AgreementRenderer returns it
     * @return array{0: string, 1: string} the text, and its closing part (empty when there is none to split off)
     */
    public static function split(string $html): array
    {
        $document = new DOMDocument;
        $read = @$document->loadHTML('<?xml encoding="UTF-8"><html><body>'.$html.'</body></html>', LIBXML_NONET);
        $body = $read ? $document->getElementsByTagName('body')->item(0) : null;

        if ($body === null) {
            return [$html, ''];
        }

        $blocks = array_values(array_filter(
            iterator_to_array($body->childNodes),
            fn (DOMNode $node): bool => $node instanceof DOMElement || trim($node->textContent) !== '',
        ));

        $closing = self::closing($blocks);

        if ($closing === []) {
            return [$html, ''];
        }

        $print = fn (array $nodes): string => implode('', array_map(fn (DOMNode $node): string => (string) $document->saveHTML($node), $nodes));
        $end = $print($closing);

        foreach ($closing as $node) {
            $node->parentNode?->removeChild($node);
        }

        return [$print(iterator_to_array($body->childNodes)), $end];
    }

    /**
     * The last section with its heading; when that is too long, its last
     * block; and when that is a long list, only the list's last item.
     *
     * @param  list<DOMNode>  $blocks
     * @return list<DOMNode>
     */
    private static function closing(array $blocks): array
    {
        $last = end($blocks);

        if (! $last instanceof DOMElement) {
            return [];
        }

        for ($i = count($blocks) - 1; $i >= 0; $i--) {
            if (in_array($blocks[$i]->nodeName, ['h1', 'h2', 'h3'], true)) {
                $section = array_slice($blocks, $i);

                if (self::fits($section)) {
                    return $section;
                }

                break;
            }
        }

        if (self::fits([$last])) {
            return [$last];
        }

        return in_array($last->nodeName, ['ul', 'ol'], true) ? self::lastItem($last) : [];
    }

    /**
     * @return list<DOMNode>
     */
    private static function lastItem(DOMElement $list): array
    {
        $items = array_values(array_filter(iterator_to_array($list->childNodes), fn (DOMNode $node): bool => $node->nodeName === 'li'));
        $item = end($items);

        if (count($items) < 2 || ! self::fits([$item])) {
            return [];
        }

        $rest = $list->cloneNode();

        // The numbering goes on where the list above stops.
        if ($list->nodeName === 'ol') {
            $rest->setAttribute('start', (string) ((int) ($list->getAttribute('start') ?: 1) + count($items) - 1));
        }

        $rest->appendChild($item);

        return [$rest];
    }

    /**
     * @param  list<DOMNode>  $nodes
     */
    private static function fits(array $nodes): bool
    {
        foreach ($nodes as $node) {
            // A table's height says little about its text, and a picture has none.
            if ($node instanceof DOMElement && ($node->nodeName === 'table' || $node->nodeName === 'img'
                || $node->getElementsByTagName('table')->length || $node->getElementsByTagName('img')->length)) {
                return false;
            }
        }

        return mb_strlen(implode('', array_map(fn (DOMNode $node): string => $node->textContent, $nodes))) <= self::LONGEST;
    }
}
