<?php
/**
 * Sanitizes rich text for CRM display, Word and PDF output.
 *
 * @package WFPotsdam
 */
/**
 * Provides the RichText component of the WFPotsdam CRM extension.
 *
 * @package WFPotsdam
 */

final class WFRichText
{
    /**
     * Stores tags for this component.
     *
     * @var array
     */
    private const TAGS = ['p', 'br', 'b', 'strong', 'i', 'em', 'u', 'ul', 'ol', 'li', 'h1', 'h2', 'h3', 'table', 'thead', 'tbody', 'tr', 'td', 'th'];

    /**
     * Escapes untrusted text for HTML output.
     *
     * @param mixed $text Text used by this operation.
     * @return string Resulting text or file location.
     */
    public static function escape($text): string
    {
        return htmlspecialchars((string)$text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Parses an HTML fragment with network access disabled.
     *
     * @param string $html Rich-text HTML fragment.
     * @return DOMDocument Result of the operation.
     */
    public static function document(string $html): DOMDocument
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        $old = libxml_use_internal_errors(true);
        try {
            $doc->loadHTML('<?xml encoding="UTF-8"><html><body>' . $html . '</body></html>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($old);
        }
        return $doc;
    }

    /**
     * Removes unsupported elements and all HTML attributes without loading external resources.
     *
     * @param string $html Rich-text HTML fragment.
     * @return string Resulting text or file location.
     */
    public static function clean(string $html): string
    {
        if (strlen($html) > 500000) {
            throw new InvalidArgumentException('Beschreibung überschreitet 500 KB.');
        }
        $doc = self::document($html);
        return self::children($doc->getElementsByTagName('body')->item(0));
    }

    /**
     * Serializes allowed child nodes while discarding active content.
     *
     * @param DOMNode $node Node used by this operation.
     * @return string Resulting text or file location.
     */
    private static function children(DOMNode $node): string
    {
        $out = '';
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMText) {
                $out .= self::escape($child->nodeValue);
            } elseif ($child instanceof DOMElement) {
                $tag = strtolower($child->tagName);
                if (in_array($tag, ['script', 'style', 'iframe', 'object', 'svg', 'math', 'img', 'video', 'audio'], true)) {
                    continue;
                }
                $content = self::children($child);
                $out .= in_array($tag, self::TAGS, true) ? '<' . $tag . '>' . ($tag === 'br' ? '' : $content . '</' . $tag . '>') : $content;
            }
        }
        return $out;
    }
}
