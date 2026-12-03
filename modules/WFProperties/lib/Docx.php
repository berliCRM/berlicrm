<?php
/**
 * Provides the Docx component of the WFPotsdam CRM extension.
 *
 * @package WFPotsdam
 */

require_once __DIR__ . '/RichText.php';

/** Minimal standards-based OOXML writer; no external conversion process. */
final class WFDocx
{
    /**
     * Escapes XML text and removes characters forbidden by the OOXML XML format.
     *
     * @param string $text Text used by this operation.
     * @return string Resulting text or file location.
     */
    private static function xml(string $text): string
    {
        return htmlspecialchars(preg_replace('/[^\x09\x0A\x0D\x20-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /**
     * Converts sanitized rich text to the Word main document part.
     *
     * @param string $html Rich-text HTML fragment.
     * @return string Resulting text or file location.
     */
    public static function documentXml(string $html): string
    {
        $doc = WFRichText::document(WFRichText::clean($html));
        $body = self::blocks($doc->getElementsByTagName('body')->item(0));
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body>'
            . $body . '<w:sectPr><w:pgSz w:w="11906" w:h="16838"/><w:pgMar w:top="1134" w:right="1134" w:bottom="1134" w:left="1134"/></w:sectPr></w:body></w:document>';
    }

    /**
     * Serializes HTML paragraphs, headings, lists and tables as Word block elements.
     *
     * @param DOMNode $node Node used by this operation.
     * @return string Resulting text or file location.
     */
    private static function blocks(DOMNode $node): string
    {
        $out = '';
        $inline = '';
        $flush = static function () use (&$out, &$inline) {
            if ($inline !== '') {
                $out .= '<w:p>' . $inline . '</w:p>';
                $inline = '';
            }
        };
        foreach ($node->childNodes as $child) {
            $tag = strtolower($child->nodeName);
            if (in_array($tag, ['p', 'h1', 'h2', 'h3', 'li'], true)) {
                $flush();
                $heading = in_array($tag, ['h1', 'h2', 'h3'], true) ? '<w:pPr><w:pStyle w:val="Heading' . substr($tag, 1) . '"/></w:pPr>' : '';
                $listMarker = '';
                if ($tag === 'li') {
                    $listMarker = '• ';
                    if (strtolower($child->parentNode->nodeName) === 'ol') {
                        $number = 1;
                        for ($previous = $child->previousSibling; $previous; $previous = $previous->previousSibling) {
                            if (strtolower($previous->nodeName) === 'li') { ++$number; }
                        }
                        $listMarker = $number . '. ';
                    }
                }
                $out .= '<w:p>' . $heading . ($listMarker !== '' ? '<w:r><w:t xml:space="preserve">' . $listMarker . '</w:t></w:r>' : '') . self::runs($child) . '</w:p>';
                // Lists nested within a list item become subsequent paragraphs.
                foreach ($child->childNodes as $nested) {
                    if (in_array(strtolower($nested->nodeName), ['ul', 'ol'], true)) {
                        $out .= self::blocks($nested);
                    }
                }
            } elseif ($tag === 'table') {
                $flush();
                $out .= '<w:tbl><w:tblPr><w:tblW w:w="0" w:type="auto"/><w:tblBorders><w:top w:val="single" w:sz="4"/><w:left w:val="single" w:sz="4"/><w:bottom w:val="single" w:sz="4"/><w:right w:val="single" w:sz="4"/><w:insideH w:val="single" w:sz="4"/><w:insideV w:val="single" w:sz="4"/></w:tblBorders></w:tblPr>';
                foreach ($child->getElementsByTagName('tr') as $row) {
                    $out .= '<w:tr>';
                    foreach ($row->childNodes as $cell) {
                        if ($cell instanceof DOMElement && in_array(strtolower($cell->tagName), ['td', 'th'], true)) {
                            $out .= '<w:tc>' . (self::blocks($cell) ?: '<w:p/>') . '</w:tc>';
                        }
                    }
                    $out .= '</w:tr>';
                }
                $out .= '</w:tbl>';
            } elseif (in_array($tag, ['ul', 'ol', 'div', 'tbody', 'thead'], true)) {
                $flush();
                $out .= self::blocks($child);
            } else {
                $inline .= self::runNode($child, []);
            }
        }
        $flush();
        return $out;
    }

    /**
     * Serializes child nodes as Word runs with inherited text formatting.
     *
     * @param DOMNode $node Node used by this operation.
     * @param array $style Style used by this operation.
     * @return string Resulting text or file location.
     */
    private static function runs(DOMNode $node, array $style = []): string
    {
        $out = '';
        foreach ($node->childNodes as $child) {
            $out .= self::runNode($child, $style);
        }
        return $out;
    }

    /**
     * Serializes one inline node with bold, italic, underline and line-break handling.
     *
     * @param DOMNode $node Node used by this operation.
     * @param array $style Style used by this operation.
     * @return string Resulting text or file location.
     */
    private static function runNode(DOMNode $node, array $style): string
    {
        if ($node instanceof DOMText) {
            $props = implode('', array_map(fn($tag) => '<w:' . $tag . '/>', array_keys($style)));
            return '<w:r>' . ($props ? '<w:rPr>' . $props . '</w:rPr>' : '') . '<w:t xml:space="preserve">' . self::xml($node->nodeValue) . '</w:t></w:r>';
        }
        $tag = strtolower($node->nodeName);
        if ($tag === 'br') {
            return '<w:r><w:br/></w:r>';
        }
        if (in_array($tag, ['ul', 'ol'], true)) {
            return '';
        }
        if (in_array($tag, ['b', 'strong', 'i', 'em', 'u'], true)) {
            $style[['strong' => 'b', 'em' => 'i'][$tag] ?? $tag] = true;
        }
        return self::runs($node, $style);
    }

    /**
     * Writes the requested permission-aware output document to a temporary file.
     *
     * @param string $html Rich-text HTML fragment.
     * @param string $path Destination or source file path.
     * @return void No return value.
     */
    public static function write(string $html, string $path): void
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('PHP-Erweiterung zip fehlt.');
        }
        $zip = new ZipArchive();
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Word-Datei konnte nicht erstellt werden.');
        }
        $parts = [
            '[Content_Types].xml' => '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/><Override PartName="/word/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.styles+xml"/></Types>',
            '_rels/.rels' => '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="word/document.xml"/></Relationships>',
            'word/document.xml' => self::documentXml($html),
            'word/_rels/document.xml.rels' => '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>',
            'word/styles.xml' => '<?xml version="1.0"?><w:styles xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:style w:type="paragraph" w:default="1" w:styleId="Normal"><w:name w:val="Normal"/><w:rPr><w:rFonts w:ascii="Calibri" w:hAnsi="Calibri"/><w:sz w:val="22"/></w:rPr></w:style><w:style w:type="paragraph" w:styleId="Heading1"><w:name w:val="heading 1"/><w:basedOn w:val="Normal"/><w:rPr><w:b/><w:sz w:val="36"/></w:rPr></w:style><w:style w:type="paragraph" w:styleId="Heading2"><w:name w:val="heading 2"/><w:basedOn w:val="Normal"/><w:rPr><w:b/><w:sz w:val="28"/></w:rPr></w:style><w:style w:type="paragraph" w:styleId="Heading3"><w:name w:val="heading 3"/><w:basedOn w:val="Normal"/><w:rPr><w:b/><w:sz w:val="24"/></w:rPr></w:style></w:styles>',
        ];
        try {
            foreach ($parts as $name => $content) {
                if (!$zip->addFromString($name, $content)) {
                    throw new RuntimeException('Word-Datei konnte nicht geschrieben werden.');
                }
            }
        } finally {
            if (!$zip->close()) {
                throw new RuntimeException('Word-Datei konnte nicht abgeschlossen werden.');
            }
        }
    }
}
