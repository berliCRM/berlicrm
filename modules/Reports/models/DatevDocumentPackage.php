<?php

/** Builds the DATEV XML Interface Online v6.0 metadata used to link receipt PDFs. */
class Reports_DatevDocumentPackage_Model
{
    const XML_NAMESPACE = 'http://xml.datev.de/bedi/tps/document/v06.0';
    const XSI_NAMESPACE = 'http://www.w3.org/2001/XMLSchema-instance';
    const MAX_PDF_BYTES = 20971520;
    const MAX_PACKAGE_BYTES = 487587840;

    public static function documentsForInvoices(array $invoices, array $existingGuids = array())
    {
        $documents = array();
        foreach ($invoices as $invoiceId => $invoice) {
            $invoiceId = (int) $invoiceId;
            $guid = isset($existingGuids[$invoiceId]) && $existingGuids[$invoiceId] !== ''
                ? (string) $existingGuids[$invoiceId] : self::uuidV4();
            $documents[(int) $invoiceId] = array(
                'guid' => $guid,
                'filename' => $guid.'.pdf',
                'invoice_no' => isset($invoice['invoice_no']) ? (string) $invoice['invoice_no'] : '',
            );
        }
        return $documents;
    }

    public static function uuidV4()
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);
        $hex = strtoupper(bin2hex($bytes));
        return substr($hex, 0, 8).'-'.substr($hex, 8, 4).'-'.substr($hex, 12, 4).'-'
            .substr($hex, 16, 4).'-'.substr($hex, 20, 12);
    }

    public static function documentXml(array $documents, $createdAt = null)
    {
        if (!$documents) {
            throw new RuntimeException('DATEV document package contains no documents.');
        }
        if (count($documents) > 4999) {
            throw new RuntimeException('DATEV document package exceeds the maximum document count.');
        }

        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->formatOutput = true;
        $archive = $dom->createElementNS(self::XML_NAMESPACE, 'archive');
        $archive->setAttributeNS(self::XSI_NAMESPACE, 'xsi:schemaLocation',
            self::XML_NAMESPACE.' Document_v060.xsd');
        $archive->setAttribute('version', '6.0');
        $archive->setAttribute('generatingSystem', 'berliCRM');
        $dom->appendChild($archive);

        $header = $dom->createElementNS(self::XML_NAMESPACE, 'header');
        $date = $dom->createElementNS(self::XML_NAMESPACE, 'date');
        $date->appendChild($dom->createTextNode($createdAt ?: date('Y-m-d\TH:i:s')));
        $header->appendChild($date);
        $archive->appendChild($header);

        $content = $dom->createElementNS(self::XML_NAMESPACE, 'content');
        foreach ($documents as $documentData) {
            self::validateDocumentData($documentData);
            $document = $dom->createElementNS(self::XML_NAMESPACE, 'document');
            $document->setAttribute('guid', $documentData['guid']);
            $document->setAttribute('type', '2');
            if ($documentData['invoice_no'] !== '') {
                $description = $dom->createElementNS(self::XML_NAMESPACE, 'description');
                $description->appendChild($dom->createTextNode('Invoice '.$documentData['invoice_no']));
                $document->appendChild($description);
            }
            $extension = $dom->createElementNS(self::XML_NAMESPACE, 'extension');
            $extension->setAttributeNS(self::XSI_NAMESPACE, 'xsi:type', 'File');
            $extension->setAttribute('name', $documentData['filename']);
            $document->appendChild($extension);
            $content->appendChild($document);
        }
        $archive->appendChild($content);

        self::validateXml($dom);
        return $dom->saveXML();
    }

    private static function validateDocumentData(array $document)
    {
        if (!isset($document['guid']) || !preg_match(
            '/\A[0-9A-F]{8}-[0-9A-F]{4}-4[0-9A-F]{3}-[89AB][0-9A-F]{3}-[0-9A-F]{12}\z/',
            $document['guid']
        )) {
            throw new RuntimeException('DATEV document GUID is invalid.');
        }
        $filename = isset($document['filename']) ? $document['filename'] : '';
        if (!preg_match('/\A[A-Za-z0-9_.-]+\.pdf\z/i', $filename) || basename($filename) !== $filename) {
            throw new RuntimeException('DATEV document filename is invalid.');
        }
    }

    private static function validateXml(DOMDocument $dom)
    {
        $schema = dirname(__DIR__).'/resources/datev/Document_v060.xsd';
        if (!is_file($schema)) {
            throw new RuntimeException('DATEV document schema is missing.');
        }
        $previous = libxml_use_internal_errors(true);
        libxml_clear_errors();
        $valid = $dom->schemaValidate($schema);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (!$valid) {
            throw new RuntimeException('DATEV document metadata does not match the v6.0 schema.');
        }
    }
}
