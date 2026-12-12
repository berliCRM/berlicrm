<?php

/*+***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0.
 * The Original Code is: berliCRM Open Source.
 *************************************************************************************/

require_once __DIR__ . '/../vendor/autoload.php';

/**
 * Global, module-independent letterhead configuration for inventory PDFs.
 */
class InventoryPdfLetterheadSettings
{
    public const TABLE = 'berli_pdfletterhead';
    public const SINGLETON_ID = 1;

    /** @var bool|null */
    private static $tableAvailable;

    /**
     * Read the configured documents and margins. Older rows use the default margins.
     *
     * @return array{first_document_id:int,continuation_document_id:int,first_footer_height_mm:?int,continuation_footer_height_mm:?int,first_top_margin_mm:?int,continuation_top_margin_mm:?int}
     */
    public static function getDocumentIds()
    {
        $empty = [
            'first_document_id' => 0, 'continuation_document_id' => 0,
            'first_footer_height_mm' => null, 'continuation_footer_height_mm' => null,
            'first_top_margin_mm' => null, 'continuation_top_margin_mm' => null,
        ];
        if (!self::tableExists()) {
            return $empty;
        }

        global $adb;
        try {
            $result = $adb->pquery(
                'SELECT * FROM ' . self::TABLE . ' WHERE id = ?',
                [self::SINGLETON_ID]
            );
            if (!$result || $adb->num_rows($result) === 0) {
                return $empty;
            }

            $row = $adb->fetchByAssoc($result);
            foreach (['first', 'continuation'] as $slot) {
                $idKey = $slot . '_document_id';
                $heightKey = $slot . '_footer_height_mm';
                $topKey = $slot . '_top_margin_mm';
                $empty[$idKey] = max(0, (int)($row[$idKey] ?? 0));
                $empty[$heightKey] = isset($row[$heightKey]) ? self::normalizeFooterHeight($row[$heightKey]) : null;
                $empty[$topKey] = self::normalizeTopMargin($row[$topKey] ?? null);
            }
            return $empty;
        } catch (Throwable $error) {
            self::log('Cannot read letterhead configuration', $error);
            return $empty;
        }
    }

    /**
     * Persist the singleton configuration. Callers must enforce administrator access.
     */
    public static function save(
        $firstDocumentId,
        $continuationDocumentId,
        $userId,
        $firstFooterHeight = null,
        $continuationFooterHeight = null,
        $firstTopMargin = null,
        $continuationTopMargin = null
    ) {
        if (!self::tableExists()) {
            throw new RuntimeException('The PDF letterhead configuration table is not installed.');
        }

        $firstDocumentId = self::normalizeId($firstDocumentId);
        $continuationDocumentId = self::normalizeId($continuationDocumentId);
        $firstFooterHeight = self::normalizeFooterHeight($firstFooterHeight);
        $continuationFooterHeight = self::normalizeFooterHeight($continuationFooterHeight);
        $firstTopMargin = self::normalizeTopMargin($firstTopMargin);
        $continuationTopMargin = self::normalizeTopMargin($continuationTopMargin);
        foreach ([$firstDocumentId, $continuationDocumentId] as $documentId) {
            if ($documentId > 0) {
                $resolved = InventoryPdfLetterheadResolver::resolveDocument($documentId);
                if (!$resolved['valid']) {
                    throw new InvalidArgumentException($resolved['message']);
                }
            }
        }

        global $adb;
        $saved = $adb->pquery(
            'INSERT INTO ' . self::TABLE . ' (id, first_document_id, continuation_document_id, first_footer_height_mm, '
            . 'continuation_footer_height_mm, first_top_margin_mm, continuation_top_margin_mm, updated_by, updated_at) '
            . 'VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE '
            . 'first_document_id = VALUES(first_document_id), continuation_document_id = VALUES(continuation_document_id), '
            . 'first_footer_height_mm = VALUES(first_footer_height_mm), continuation_footer_height_mm = VALUES(continuation_footer_height_mm), '
            . 'first_top_margin_mm = VALUES(first_top_margin_mm), continuation_top_margin_mm = VALUES(continuation_top_margin_mm), '
            . 'updated_by = VALUES(updated_by), updated_at = VALUES(updated_at)',
            [self::SINGLETON_ID, $firstDocumentId ?: null, $continuationDocumentId ?: null,
                $firstFooterHeight, $continuationFooterHeight, $firstTopMargin, $continuationTopMargin, (int)$userId, date('Y-m-d H:i:s')]
        );
        if (!$saved) {
            throw new RuntimeException('Cannot save letterhead configuration.');
        }
    }

    public static function normalizeFooterHeight($height): ?int
    {
        return self::normalizeMillimetres($height, 'LBL_LETTERHEAD_FOOTER_HEIGHT_INVALID');
    }

    public static function normalizeTopMargin($margin): ?int
    {
        return self::normalizeMillimetres($margin, 'LBL_LETTERHEAD_TOP_MARGIN_INVALID');
    }

    private static function normalizeMillimetres($value, string $errorLabel): ?int
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }
        if ((!is_string($value) && !is_int($value)) || !preg_match('/\A[0-9]{1,3}\z/', trim((string)$value))
            || (int)$value > 100) {
            throw new InvalidArgumentException($errorLabel);
        }
        return (int)$value;
    }

    public static function tableExists()
    {
        if (self::$tableAvailable !== null) {
            return self::$tableAvailable;
        }

        global $adb;
        if (!isset($adb)) {
            return self::$tableAvailable = false;
        }
        try {
            $result = $adb->pquery(
                'SELECT COUNT(*) AS table_count FROM information_schema.tables '
                . 'WHERE table_schema = DATABASE() AND table_name = ?',
                [self::TABLE]
            );
            return self::$tableAvailable = ($result && (int)$adb->query_result($result, 0, 'table_count') === 1);
        } catch (Throwable $error) {
            self::log('Cannot check letterhead configuration schema', $error);
            return self::$tableAvailable = false;
        }
    }

    public static function resetTableAvailabilityCache()
    {
        self::$tableAvailable = null;
    }

    private static function normalizeId($value)
    {
        if ($value === null || $value === '' || $value === false || $value === 0 || $value === '0') {
            return 0;
        }
        if (!is_scalar($value) || !preg_match('/\A[1-9][0-9]*\z/', (string)$value)) {
            throw new InvalidArgumentException('Invalid letterhead Document ID.');
        }
        return (int)$value;
    }

    public static function log($message, ?Throwable $error = null)
    {
        $details = $error ? ': ' . $error->getMessage() : '';
        error_log('Inventory PDF letterhead: ' . $message . $details);
    }
}
/**
 * Resolves CRM Documents to safe, importable, single-page PDF files.
 */
class InventoryPdfLetterheadResolver
{
    /** @var array<int,array<string,mixed>> */
    private static $cache = [];

    /**
     * @return array{valid:bool,id:int,label:string,path:?string,message:string,width:?float,height:?float}
     */
    public static function resolveDocument($documentId)
    {
        $documentId = (int)$documentId;
        if ($documentId <= 0) {
            return self::result(0, '', null, true, '', null, null);
        }
        if (isset(self::$cache[$documentId])) {
            return self::$cache[$documentId];
        }

        global $adb;
        try {
            $result = $adb->pquery(
                'SELECT n.notesid, n.title AS notes_title, n.filename, n.filetype, n.filelocationtype, n.filestatus, '
                . 'a.attachmentsid, a.path, a.name '
                . 'FROM vtiger_notes n INNER JOIN vtiger_crmentity c ON c.crmid = n.notesid AND c.deleted = 0 '
                . 'INNER JOIN vtiger_seattachmentsrel r ON r.crmid = n.notesid '
                . 'INNER JOIN vtiger_attachments a ON a.attachmentsid = r.attachmentsid '
                . 'WHERE n.notesid = ? ORDER BY a.attachmentsid DESC LIMIT 1',
                [$documentId]
            );
            if (!$result || $adb->num_rows($result) === 0) {
                return self::$cache[$documentId] = self::invalid($documentId, '', 'The selected letterhead Document no longer exists.');
            }

            $label = decode_html((string)$adb->query_result($result, 0, 'notes_title'));
            $filename = decode_html((string)$adb->query_result($result, 0, 'name'));
            if ($adb->query_result($result, 0, 'filelocationtype') !== 'I'
                || !(int)$adb->query_result($result, 0, 'filestatus')) {
                return self::$cache[$documentId] = self::invalid($documentId, $label, 'Letterhead Documents must be active, internally stored files.');
            }
            // Upload MIME metadata comes from the browser and can be generic or incorrect.
            // Validate the extension here, then the actual PDF signature and pages below.
            if (strtolower(pathinfo($filename, PATHINFO_EXTENSION)) !== 'pdf') {
                return self::$cache[$documentId] = self::invalid($documentId, $label, 'The selected letterhead Document is not a PDF.');
            }

            $storedPath = rtrim((string)$adb->query_result($result, 0, 'path'), '/\\');
            $attachmentId = (int)$adb->query_result($result, 0, 'attachmentsid');
            $candidate = $storedPath . DIRECTORY_SEPARATOR . $attachmentId . '_' . $filename;
            if (!self::isAbsolutePath($candidate)) {
                $root = rtrim((string)vglobal('root_directory'), '/\\');
                if ($root === '') {
                    $root = dirname(__DIR__);
                }
                $candidate = $root . DIRECTORY_SEPARATOR . ltrim($candidate, '/\\');
            }
            $path = realpath($candidate);
            if ($path === false || is_link($candidate) || !is_file($path) || !is_readable($path)) {
                return self::$cache[$documentId] = self::invalid($documentId, $label, 'The selected letterhead PDF is missing or unreadable.');
            }
            $handle = fopen($path, 'rb');
            $signature = $handle ? fread($handle, 5) : false;
            if (is_resource($handle)) {
                fclose($handle);
            }
            if ($signature !== '%PDF-') {
                return self::$cache[$documentId] = self::invalid($documentId, $label, 'The selected file is not a valid PDF.');
            }

            $probe = new InventoryPdfDocument('P', 'mm', 'A4', true, 'UTF-8');
            $pageCount = $probe->setSourceFile($path);
            if ($pageCount !== 1) {
                return self::$cache[$documentId] = self::invalid($documentId, $label, 'A letterhead PDF must contain exactly one page.');
            }
            $template = $probe->importPage(1, 'MediaBox');
            $size = $probe->getTemplateSize($template);

            return self::$cache[$documentId] = self::result(
                $documentId,
                $label !== '' ? $label : $filename,
                $path,
                true,
                '',
                isset($size['width']) ? (float)$size['width'] : null,
                isset($size['height']) ? (float)$size['height'] : null
            );
        } catch (Throwable $error) {
            InventoryPdfLetterheadSettings::log('Cannot resolve Document ' . $documentId, $error);
            return self::$cache[$documentId] = self::invalid($documentId, '', 'The selected letterhead PDF cannot be imported.');
        }
    }

    public static function resetCache()
    {
        self::$cache = [];
    }

    private static function invalid($id, $label, $message)
    {
        return self::result($id, $label, null, false, $message, null, null);
    }

    private static function result($id, $label, $path, $valid, $message, $width, $height)
    {
        return [
            'valid' => (bool)$valid,
            'id' => (int)$id,
            'label' => (string)$label,
            'path' => $path,
            'message' => (string)$message,
            'width' => $width,
            'height' => $height,
        ];
    }

    private static function isAbsolutePath($path)
    {
        return $path !== '' && ($path[0] === '/' || $path[0] === '\\' || preg_match('/\A[A-Za-z]:[\\\\\/]/', $path));
    }
}

// TCPDF 7 uses the native tc-lib-pdf importer. TCPDF 6 uses the FPDI adapter.
if (method_exists(\TCPDF::class, 'engine')) {
    class InventoryPdfDocumentBase extends \TCPDF
    {
        private string $letterheadSource;

        public function setSourceFile($path)
        {
            $engine = $this->engine();
            $this->letterheadSource = $engine->setImportSourceFile($path, ['strict_limits' => true]);
            return $engine->getSourcePageCount($this->letterheadSource);
        }

        public function importPage($page, $box = 'MediaBox')
        {
            return $this->engine()->importPage($this->letterheadSource, $page, ['box' => $box]);
        }

        public function getTemplateSize($template)
        {
            $engine = $this->engine();
            return [
                'width' => $engine->toUnit($template->getWidth()),
                'height' => $engine->toUnit($template->getHeight()),
            ];
        }

        public function useTemplate($template, $x = 0, $y = 0, $width = null, $height = null, $adjustPageSize = false)
        {
            return $this->engine()->useImportedPage($template, $x, $y, $width, $height, ['keepAspectRatio' => false]);
        }
    }
} else {
    class InventoryPdfDocumentBase extends \setasign\Fpdi\Tcpdf\Fpdi
    {
    }
}

/**
 * Shared PDF base for the inventory modules.
 */
class InventoryPdfDocument extends InventoryPdfDocumentBase
{
    private const LETTERHEAD_FOOTER_DEFAULT_MM = 30;
    private const LETTERHEAD_FOOTER_CLEARANCE_MM = 5;

    private $standardBreakMargin;
    private $standardTopMargin;
    protected array $letterheadTopMargins = [];
    /** @var array<string,array<string,mixed>> */
    protected $letterheadTemplates = [];
    /** @var array<string,bool> */
    protected $letterheadWarnings = [];
    private bool $addingPage = false;
    protected array $preparedLetterheadPages = [];

    public function configureLetterheads(array $letterheads)
    {
        $this->standardBreakMargin = $this->getBreakMargin();
        $this->standardTopMargin = $this->getMargins()['top'];
        foreach (['first', 'continuation'] as $slot) {
            if (empty($letterheads[$slot]['path'])) {
                continue;
            }
            try {
                $count = $this->setSourceFile($letterheads[$slot]['path']);
                if ($count !== 1) {
                    throw new RuntimeException('The source must contain exactly one page.');
                }
                $template = $this->importPage(1, 'MediaBox');
                $size = $this->getTemplateSize($template);
                $this->letterheadTemplates[$slot] = [
                    'template' => $template, 'size' => $size,
                    'footer_height_mm' => $letterheads[$slot]['footer_height_mm'] ?? null,
                    'top_margin_mm' => $letterheads[$slot]['top_margin_mm'] ?? null,
                ];
            } catch (Throwable $error) {
                $this->warnOnce($slot, 'Cannot import ' . $slot . ' page letterhead', $error);
            }
        }
        return $this;
    }

    public function hasConfiguredLetterhead()
    {
        return !empty($this->letterheadTemplates);
    }

    public function AddPage($orientation = '', $format = '', $keepmargins = false, $tocpage = false)
    {
        $existingPages = $this->getNumPages();
        if (method_exists(\TCPDF::class, 'engine') && $this->getPage() < $existingPages) {
            $this->setPage($this->getPage() + 1, true);
            return;
        }
        $this->addingPage = true;
        try {
            parent::AddPage($orientation, $format, $keepmargins, $tocpage);
        } finally {
            $this->addingPage = false;
        }
        if ($this->getPage() <= $existingPages) {
            return;
        }
        if ($this->standardTopMargin !== null && $this->getMargins()['top'] != $this->standardTopMargin) {
            $this->setContentTopMargin($this->standardTopMargin);
        }
        if ($this->standardBreakMargin !== null && $this->getAutoPageBreak()) {
            $this->setContentBreakMargin($this->standardBreakMargin);
        }
        $template = $this->placeLetterhead();
        if ($template === null) {
            return;
        }
        if ($this->getAutoPageBreak()) {
            $this->setContentBreakMargin($this->letterheadBreakMargin($template));
        }
        if ($this->PageNo() > 1 && $template['top_margin_mm'] > $this->standardTopMargin) {
            $this->setContentTopMargin($template['top_margin_mm']);
        }
    }

    public function setPage($page, $resetmargins = false)
    {
        parent::setPage($page, $resetmargins);
        if (method_exists(\TCPDF::class, 'engine')) {
            $dimensions = $this->getPageDimensions();
            $y = $this->GetY();
            $this->setTopMargin($dimensions['tm']);
            $this->setAutoPageBreak($dimensions['pb'], $dimensions['bm']);
            $this->setY($resetmargins ? $dimensions['tm'] : $y, false);
        }
    }

    protected function ambientPageContent(): string
    {
        // Flowing TCPDF 7 cells can create continuation pages directly in the engine.
        $page = $this->getPage();
        if (!$this->addingPage && $page > 1 && !isset($this->preparedLetterheadPages[$page])) {
            $template = $this->placeLetterhead();
            if ($this->standardTopMargin !== null && $this->standardBreakMargin !== null) {
                $this->setFlowPageMargins($page - 1, $template);
            }
        }
        return parent::ambientPageContent();
    }

    /**
     * The engine clones the preceding page when a cell flows across pages.
     * Its public API cannot replace the cloned margins on an existing page.
     */
    private function setFlowPageMargins(int $pageId, ?array $template): void
    {
        $pageManager = $this->engine()->page;
        $page = $pageManager->getPage($pageId);
        $top = max($this->standardTopMargin, $template['top_margin_mm'] ?? 0);
        $bottom = $template !== null && $page['autobreak']
            ? $this->letterheadBreakMargin($template)
            : $this->standardBreakMargin;
        if ($top == $page['margin']['CT'] && $bottom == $page['margin']['CB']) {
            return;
        }

        $page['margin']['CT'] = $top;
        $page['margin']['CB'] = $bottom;
        $pageManager->sanitizeMargins($page);
        foreach ($page['region'] as &$region) {
            $region['RY'] = $region['y'] = $page['margin']['CT'];
            $region['RH'] = $page['height'] - $region['RY'] - $page['margin']['CB'];
        }
        unset($region);

        // The facade uses the same page storage to move deferred headers behind the body.
        $storage = new \ReflectionProperty(\Com\Tecnick\Pdf\Page\Page::class, 'page');
        $pages = $storage->getValue($pageManager);
        $pages[$pageId] = $page;
        $storage->setValue($pageManager, $pages);
    }

    private function placeLetterhead(): ?array
    {
        $page = $this->getPage();
        if (isset($this->preparedLetterheadPages[$page])) {
            return null;
        }
        $this->preparedLetterheadPages[$page] = true;
        $slot = $page === 1 ? 'first' : 'continuation';
        if (empty($this->letterheadTemplates[$slot])) {
            return null;
        }

        $template = $this->letterheadTemplates[$slot];
        $width = $this->getPageWidth();
        $height = $this->getPageHeight();
        $sourceWidth = isset($template['size']['width']) ? (float)$template['size']['width'] : 0.0;
        $sourceHeight = isset($template['size']['height']) ? (float)$template['size']['height'] : 0.0;
        if (!$this->letterheadMatchesPage($template, $width, $height)) {
            $this->warnOnce($slot, sprintf(
                '%s letterhead size %.1fx%.1f mm does not match output page %.1fx%.1f mm',
                ucfirst($slot),
                $sourceWidth,
                $sourceHeight,
                $width,
                $height
            ));
            unset($this->letterheadTemplates[$slot]);
            return null;
        }

        try {
            $this->useTemplate($template['template'], 0, 0, $width, $height, false);
        } catch (Throwable $error) {
            $this->warnOnce($slot, 'Cannot apply ' . $slot . ' page letterhead', $error);
            unset($this->letterheadTemplates[$slot]);
            return null;
        }
        if ($template['top_margin_mm'] !== null) {
            $this->letterheadTopMargins[$page] = $template['top_margin_mm'];
        }
        return $template;
    }

    /**
     * TCPDF 7 records margins when the engine creates the page.
     */
    protected function buildPageData(mixed $orientation, mixed $format): array
    {
        $data = parent::buildPageData($orientation, $format);
        $data['margin']['CT'] = $this->standardTopMargin ?? $data['margin']['CT'];
        $data['margin']['CB'] = $this->standardBreakMargin ?? $data['margin']['CB'];
        $slot = $this->getNumPages() === 0 ? 'first' : 'continuation';
        $template = $this->letterheadTemplates[$slot] ?? null;
        if ($template === null) {
            return $data;
        }

        $page = $this->engine()->page;
        if (isset($data['width'], $data['height'])) {
            [$width, $height] = $page->getPageOrientedSize($data['width'], $data['height'], $data['orientation']);
        } else {
            [$width, $height] = $page->getPageFormatSize($data['format'], $data['orientation']);
            $width /= $this->getScaleFactor();
            $height /= $this->getScaleFactor();
        }
        if ($this->letterheadMatchesPage($template, $width, $height)) {
            if ($data['autobreak']) {
                $data['margin']['CB'] = $this->letterheadBreakMargin($template);
            }
            if ($slot === 'continuation' && $template['top_margin_mm'] !== null) {
                $data['margin']['CT'] = max($data['margin']['CT'], $template['top_margin_mm']);
            }
        }
        return $data;
    }

    private function letterheadMatchesPage(array $template, float $width, float $height): bool
    {
        return abs(($template['size']['width'] ?? 0.0) - $width) <= 2.0
            && abs(($template['size']['height'] ?? 0.0) - $height) <= 2.0;
    }

    private function letterheadBreakMargin(array $template)
    {
        $height = $template['footer_height_mm']
            ?? max(self::LETTERHEAD_FOOTER_DEFAULT_MM, $this->standardBreakMargin);
        return max($this->standardBreakMargin, $height + self::LETTERHEAD_FOOTER_CLEARANCE_MM);
    }

    public function getLetterheadContentStartY(float $defaultY): float
    {
        return max($defaultY, $this->letterheadTopMargins[$this->getPage()] ?? $defaultY);
    }

    private function setContentTopMargin($margin): void
    {
        $this->setTopMargin($margin);
        $this->setY($margin);
        // TCPDF restores this value when MultiCell revisits a page.
        if (property_exists($this, 'pagedim')) {
            $this->pagedim[$this->getPage()]['tm'] = $margin;
        }
    }

    private function setContentBreakMargin($margin): void
    {
        $this->setAutoPageBreak(true, $margin);
        // TCPDF restores this value when MultiCell revisits a page.
        if (property_exists($this, 'pagedim')) {
            $this->pagedim[$this->getPage()]['bm'] = $margin;
        }
    }

    public function writeClosingText(string $text, float $width, float $minimumHeight, float $startY): void
    {
        if (trim($text) === '') {
            return;
        }

        $top = $this->getMargins()['top'];
        $startY = max($top, $startY);
        $left = $this->getMargins()['left'];
        $page = $this->getPage();

        if ($startY <= $top) {
            $this->MultiCell($width, $minimumHeight, $text, 0, 'L', false, 1, $left, $top);
            return;
        }

        if ($startY + $minimumHeight <= $this->getPageHeight() - $this->getBreakMargin()) {
            $this->startTransaction();
            try {
                $this->MultiCell($width, $minimumHeight, $text, 0, 'L', false, 1, $left, $startY);
                if ($this->getPage() === $page && $this->GetY() <= $this->getPageHeight() - $this->getBreakMargin() + 0.0001) {
                    $this->commitTransaction();
                    return;
                }
            } finally {
                // A committed transaction has no snapshot left to roll back.
                $this->rollbackTransaction(true);
            }
        }

        $this->AddPage();
        $this->MultiCell($width, $minimumHeight, $text, 0, 'L', false, 1, $left, $this->getMargins()['top']);
    }

    private function warnOnce($key, $message, ?Throwable $error = null)
    {
        if (isset($this->letterheadWarnings[$key])) {
            return;
        }
        $this->letterheadWarnings[$key] = true;
        InventoryPdfLetterheadSettings::log($message, $error);
    }
}

/**
 * Central entry point used by all inventory PDF creators.
 */
class InventoryPdfGenerator
{
    /** Return the single organization-details row used by every inventory module. */
    public static function organizationDetails($decodeValues = false)
    {
        global $adb;
        $result = $adb->pquery('SELECT * FROM vtiger_organizationdetails', []);
        if (!$result || $adb->num_rows($result) === 0) {
            return [];
        }
        $row = $adb->query_result_rowdata($result, 0);
        if ($decodeValues) {
            foreach ($row as $key => $value) {
                $row[$key] = decode_html((string)$value);
            }
        }
        return $row;
    }

    /** Populate the legacy globals consumed by the existing header/footer templates. */
    public static function populateOrganizationGlobals()
    {
        $details = self::organizationDetails(false);

        $map = [
            'org_management' => 'management',
            'org_irsname' => 'irsname',
            'org_name' => 'organizationname',
            'org_address' => 'address',
            'org_city' => 'city',
            'org_code' => 'code',
            'org_country' => 'country',
            'org_vatid' => 'vatid',
            'org_state' => 'state',
            'org_taxid' => 'tax_id',
            'org_phone' => 'phone',
            'org_website' => 'website',
            'org_fax' => 'fax',
            'logo_name' => 'logoname',
            'bank_name' => 'bankname',
            'bank_street' => 'bankstreet',
            'bank_city' => 'bankcity',
            'bank_zip' => 'bankzip',
            'bank_country' => 'bankcountry',
            'bank_account' => 'bankaccount',
            'bank_routing' => 'bankrouting',
            'bank_iban' => 'bankiban',
            'bank_swift' => 'bankswift',
        ];

        foreach ($map as $target => $source) {
            $value = isset($details[$source]) ? $details[$source] : '';
            $GLOBALS[$target] = $target === 'logo_name' ? decode_html($value) : $value;
        }
        return $details;
    }

    /** Return a normalized user/group owner context for inventory PDF headers and footers. */
    public static function ownerDetails($recordId, $organizationPhone = '')
    {
        global $adb;
        $owners = getRecordOwnerId($recordId);
        $ownerType = '';
        foreach ($owners as $type => $id) {
            $ownerType = $type;
        }
        if ($ownerType === 'Users') {
            $result = $adb->pquery(
                'SELECT u.*, c.smownerid FROM vtiger_users u INNER JOIN vtiger_crmentity c ON u.id = c.smownerid WHERE c.crmid = ?',
                [$recordId]
            );
            return [
                'last_name' => $adb->query_result($result, 0, 'last_name'),
                'first_name' => $adb->query_result($result, 0, 'first_name'),
                'id' => $adb->query_result($result, 0, 'smownerid'),
                'phone' => $adb->query_result($result, 0, 'phone_work'),
                'email' => $adb->query_result($result, 0, 'email1'),
                'title' => decode_html(trim((string)$adb->query_result($result, 0, 'title'))),
            ];
        }

        $result = $adb->pquery(
            'SELECT g.*, c.smownerid FROM vtiger_groups g INNER JOIN vtiger_crmentity c ON g.groupid = c.smownerid WHERE c.crmid = ?',
            [$recordId]
        );
        return [
            'last_name' => '',
            'first_name' => $adb->query_result($result, 0, 'groupname'),
            'id' => $adb->query_result($result, 0, 'smownerid'),
            'phone' => $organizationPhone,
            'email' => '',
            'title' => '',
        ];
    }

    /**
     * Apply the common TCPDF setup shared by Quote, SalesOrder, PurchaseOrder and Invoice.
     * Module adapters supply only document metadata and their legacy footer subclass.
     */
    public static function initializeDocument(InventoryPdfDocument $pdf, array $options)
    {
        $pdf->SetFont($options['font'], ' ', $options['font_size']);
        $pdf->setPrintHeader(false);
        $pdf->SetMargins(PDF_MARGIN_LEFT, PDF_MARGIN_TOP, PDF_MARGIN_RIGHT);
        $pdf->SetHeaderMargin(PDF_MARGIN_HEADER);
        $pdf->SetFooterMargin(PDF_MARGIN_FOOTER);
        $pdf->SetTitle($options['title']);
        $pdf->SetAuthor($options['author']);
        $pdf->SetSubject($options['subject']);
        $pdf->SetCreator('CRM System berliCRM: www.crm-now.de ');
        $keywords = isset($options['keywords']) ? $options['keywords'] : [];
        $pdf->SetKeywords(is_array($keywords) ? implode(', ', $keywords) : (string)$keywords);
        $pdf->SetAutoPageBreak(true, PDF_MARGIN_FOOTER);
        $pdf->setImageScale(PDF_IMAGE_SCALE_RATIO);
        if (isset($options['language'])) {
            $pdf->setLanguageArray($options['language']);
        }
        self::configureDocument($pdf, isset($options['legacy_letterhead']) ? $options['legacy_letterhead'] : null);
        return $pdf;
    }

    public static function shouldHideDiscountColumn(array $settings, string $taxType, array $positionDiscounts): bool
    {
        if ($taxType !== 'group' || ($settings['hideemptydiscount'] ?? 'true') !== 'true') {
            return false;
        }

        foreach ($positionDiscounts as $discount) {
            if ((float) $discount !== 0.0) {
                return false;
            }
        }
        return true;
    }

    /** Calculate the legacy 1/2/4 bit mask used by the inventory body templates. */
    public static function productDetailMask(array $settings, $prefix)
    {
        $mask = 0;
        foreach (['name', 'des', 'com'] as $index => $suffix) {
            if (isset($settings[$prefix . $suffix]) && $settings[$prefix . $suffix] === 'true') {
                $mask += (1 << $index);
            }
        }
        return $mask;
    }

    public static function configureDocument(InventoryPdfDocument $pdf, $legacyFallbackPath = null)
    {
        $ids = InventoryPdfLetterheadSettings::getDocumentIds();
        $letterheads = [];
        foreach (['first', 'continuation'] as $slot) {
            if ($ids[$slot . '_document_id'] <= 0) {
                continue;
            }
            $resolved = InventoryPdfLetterheadResolver::resolveDocument($ids[$slot . '_document_id']);
            if ($resolved['valid']) {
                $resolved['footer_height_mm'] = $ids[$slot . '_footer_height_mm'];
                $resolved['top_margin_mm'] = $ids[$slot . '_top_margin_mm'];
                $letterheads[$slot] = $resolved;
            } else {
                InventoryPdfLetterheadSettings::log($resolved['message']);
            }
        }

        $hasGlobalSelection = $ids['first_document_id'] > 0 || $ids['continuation_document_id'] > 0;
        if (!$hasGlobalSelection && is_string($legacyFallbackPath) && $legacyFallbackPath !== '' && is_file($legacyFallbackPath)) {
            $fallback = ['path' => realpath($legacyFallbackPath)];
            $letterheads = ['first' => $fallback, 'continuation' => $fallback];
        }
        return $pdf->configureLetterheads($letterheads);
    }
}
