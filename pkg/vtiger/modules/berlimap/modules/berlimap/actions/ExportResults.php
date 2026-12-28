<?php
/**
 * Exports the ordered, authorized map result rows as PDF or GPX.
 *
 * @package berlimap
 */

require_once 'modules/berlimap/lib/MapData.php';
require_once 'modules/berlimap/lib/Route.php';
require_once 'vendor/autoload.php';

class berlimap_ExportResults_Action extends Vtiger_Action_Controller
{
    /** Validate the native authenticated request and CSRF token. */
    public function validateRequest(Vtiger_Request $request): bool
    {
        return $request->validateWriteAccess();
    }

    /** Require access to the map module. */
    public function checkPermission(Vtiger_Request $request)
    {
        BerliMapRecords::requireModule('berlimap');
    }

    /** Resolve and authorize the result rows before rendering the selected format. */
    public function process(Vtiger_Request $request): void
    {
        $format = $request->get('format');
        if (!in_array($format, ['pdf', 'gpx'], true)) {
            throw new AppException(vtranslate('LBL_MAP_EXPORT_FAILED', 'berlimap'));
        }
        $ids = $this->recordIds($request->get('recordIds'));
        $module = $request->get('targetModule');
        $radius = null;
        if ($request->has('area')) {
            try {
                $radius = BerliMapSpatial::parse($request->get('area'));
            } catch (InvalidArgumentException $exception) {
                throw new AppException(vtranslate('LBL_MAP_INVALID_AREA', 'berlimap'));
            }
            if ($radius['type'] !== 'radius') {
                throw new AppException(vtranslate('LBL_MAP_INVALID_AREA', 'berlimap'));
            }
        }

        $context = BerliMapRecords::context($module, $request->get('vid'), true);
        $idColumn = $context['mapping']['id'];
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $db = PearDatabase::getInstance();
        $result = $db->pquery('SELECT * FROM (' . $context['sql'] . ') result_rows WHERE '
            . $idColumn . ' IN (' . $placeholders . ')', $ids);
        if (!$result) {
            throw new AppException(vtranslate('LBL_MAP_EXPORT_FAILED', 'berlimap'));
        }

        $rows = [];
        while ($row = $db->fetchByAssoc($result)) {
            $id = (int) $row[$idColumn];
            if (!Users_Privileges_Model::isPermitted($module, 'DetailView', $id)) {
                continue;
            }

            $location = BerliMapRecords::location($module, $row, $context);
            $location['country'] = html_entity_decode((string) ($row[$context['mapping']['country']] ?? ''), ENT_QUOTES, 'UTF-8');
            if (!BerliMapSpatial::validPoint($row['spatial_lng'] ?? null, $row['spatial_lat'] ?? null)
                || !BerliMapRecords::cacheMatches($row, $context['mapping'])) {
                throw new AppException(vtranslate('LBL_MAP_EXPORT_FAILED', 'berlimap'));
            }
            $location['longitude'] = (float) $row['spatial_lng'];
            $location['latitude'] = (float) $row['spatial_lat'];
            if ($radius) {
                $location['distance'] = BerliMapSpatial::distance(
                    $radius['longitude'], $radius['latitude'], $location['longitude'], $location['latitude']
                );
            }
            $rows[$id] = $location;
        }
        if (count($rows) !== count($ids)) {
            throw new AppException(vtranslate('LBL_MAP_EXPORT_FAILED', 'berlimap'));
        }

        $rows = BerliMapRoute::order(array_map(static fn(int $id) => $rows[$id], $ids));
        $filename = 'karten-trefferliste.' . $format;
        if ($format === 'gpx') {
            $contents = $this->renderGpx($rows);
            header('Content-Type: application/gpx+xml; charset=UTF-8');
        } else {
            $contents = $this->renderPdf($rows, $radius)->Output($filename, 'S');
            header('Content-Type: application/pdf');
        }
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        echo $contents;
    }

    /** Validate, deduplicate and preserve the order of the requested IDs. */
    private function recordIds($values): array
    {
        if (!is_array($values) || !$values || count($values) > BerliMapData::LIMIT) {
            throw new AppException(vtranslate('LBL_MAP_EXPORT_FAILED', 'berlimap'));
        }
        $ids = [];
        foreach ($values as $value) {
            $id = (is_string($value) || is_int($value))
                ? filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
                : false;
            if ($id === false) {
                throw new AppException(vtranslate('LBL_MAP_EXPORT_FAILED', 'berlimap'));
            }
            $ids[$id] = $id;
        }
        return array_values($ids);
    }

    /** Render the route as a branded, paginated result list. */
    private function renderPdf(array $rows, ?array $radius): TCPDF
    {
        $translate = static fn(string $key): string => vtranslate($key, 'berlimap');
        $escape = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $title = $translate('LBL_MAP_RESULTS');
        $user = Users_Record_Model::getCurrentUserModel();
        $decimal = $user->get('currency_decimal_separator') ?: '.';

        $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8');
        $pdf->setPrintHeader(false);
        // TCPDF can draw its default header on pages created by the HTML table.
        $pdf->setHeaderData('', 0, '', '', [255, 255, 255], [255, 255, 255]);
        $pdf->setPrintFooter(true);
        $pdf->setFooterFont(['dejavusans', '', 8]);
        $pdf->setFooterData([77, 95, 109], [216, 226, 233]);
        $pdf->setFooterMargin(10);
        $pdf->setLanguageArray(['w_page' => $translate('LBL_MAP_PDF_PAGE')]);
        $pdf->SetTitle($title);
        $pdf->SetMargins(15, 15, 15);
        $pdf->SetAutoPageBreak(true, 18);
        $pdf->AddPage();
        $this->renderPdfHeading($pdf, $title, $this->formatPdfTimestamp($user, $translate('LBL_MAP_PDF_CREATED')));

        $pdf->SetTextColor(55, 75, 89);
        $pdf->SetFont('dejavusans', '', 9);
        $pdf->MultiCell(0, 4.5, $translate('LBL_MAP_PDF_ROUTE_NOTE'), 0, 'L');
        if ($radius !== null) {
            $pdf->Ln(2);
            $pdf->SetFont('dejavusans', 'B', 9);
            $pdf->MultiCell(0, 4.5, sprintf(
                $translate('LBL_MAP_PDF_SEARCH_CENTER'),
                number_format($radius['latitude'], 5, $decimal, ''),
                number_format($radius['longitude'], 5, $decimal, ''),
                number_format($radius['radius'], 1, $decimal, '')
            ), 0, 'L');
            $pdf->SetFont('dejavusans', '', 9);
            $pdf->MultiCell(0, 4.5, $translate('LBL_MAP_CENTER_DISTANCE_NOTE'), 0, 'L');
        }
        $pdf->Ln(4);

        $columns = [
            [8, '#', 'right'],
            [33, $translate('LBL_MAP_NAME'), 'left'],
            [$radius !== null ? 45 : 59, $translate('LBL_MAP_PDF_ADDRESS'), 'left'],
        ];
        if ($radius !== null) {
            $columns[] = [14, $translate('LBL_MAP_PDF_CENTER_DISTANCE'), 'right'];
        }

        $table = '<table width="100%" border="0" cellpadding="5"><thead>'
            . '<tr style="background-color:#e6eff5;color:#204357;font-weight:bold;">';
        foreach ($columns as [$width, $label, $align]) {
            $table .= '<th width="' . $width . '%" align="' . $align . '">' . $escape($label) . '</th>';
        }
        $table .= '</tr></thead><tbody>';
        foreach ($rows as $index => $row) {
            $cells = [
                (string) ($index + 1),
                $escape($row['name']),
                implode('<br>', array_map($escape, $this->address($row))),
            ];
            if ($radius !== null) {
                $cells[] = isset($row['distance']) ? number_format($row['distance'], 2, $decimal, '') . ' km' : '–';
            }
            $background = $index % 2 === 0 ? '#ffffff' : '#f4f8fa';
            $table .= '<tr nobr="true" style="background-color:' . $background . ';">';
            foreach ($columns as $column => [$width, , $align]) {
                $table .= '<td width="' . $width . '%" align="' . $align
                    . '" style="border-bottom:0.35pt solid #dce5eb;">' . $cells[$column] . '</td>';
            }
            $table .= '</tr>';
        }
        $pdf->SetTextColor(37, 58, 72);
        $pdf->writeHTML($table . '</tbody></table>');
        return $pdf;
    }

    /** Format the creation time with the exporting user's saved CRM preferences. */
    private function formatPdfTimestamp(Users_Record_Model $user, string $label): string
    {
        $db = PearDatabase::getInstance();
        $result = $db->pquery('SELECT time_zone, date_format, hour_format FROM vtiger_users WHERE id = ?', [$user->getId()]);
        // The privilege file can still contain the preferences from an earlier login.
        $preferences = $result ? $db->fetchByAssoc($result) : [];
        $timeZone = $preferences['time_zone'] ?? $user->get('time_zone');
        $dateFormat = $preferences['date_format'] ?? $user->get('date_format');
        $hourFormat = $preferences['hour_format'] ?? $user->get('hour_format');

        try {
            $created = new DateTimeImmutable('now', new DateTimeZone($timeZone ?: date_default_timezone_get()));
        } catch (Exception $exception) {
            $created = new DateTimeImmutable();
        }
        $date = DateTimeField::__convertToUserFormat($created->format('Y-m-d'), $dateFormat ?: 'dd-mm-yyyy');
        $time = $created->format((string) $hourFormat === '12' ? 'g:i A' : 'H:i');
        return sprintf($label, $date, $time, $created->format('T'));
    }

    /** Draw the document heading and fit the saved company logo within the header. */
    private function renderPdfHeading(TCPDF $pdf, string $title, string $createdAt): void
    {
        $margins = $pdf->getMargins();
        $right = $pdf->getPageWidth() - $margins['right'];
        $pdf->SetTextColor(27, 55, 73);
        $pdf->SetFont('dejavusans', 'B', 22);
        $pdf->Cell(118, 10, $title, 0, 1, 'L');
        $pdf->SetTextColor(77, 95, 109);
        $pdf->SetFont('dejavusans', '', 9);
        $pdf->Cell(118, 7, $createdAt, 0, 1, 'L');

        $company = Settings_Vtiger_CompanyDetails_Model::getInstance();
        $logo = $company->get('logoname') ? $company->getLogoPath() : '';
        $logoPath = $logo === '' ? false : realpath($logo);
        $directory = realpath($company->logoPath);
        $info = $logoPath && $directory && str_starts_with($logoPath, $directory . DIRECTORY_SEPARATOR)
            && is_readable($logoPath) ? @getimagesize($logoPath) : false;
        if ($info && $info[0] > 0 && $info[1] > 0 && in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_GIF], true)) {
            $scale = min(42 / $info[0], 16 / $info[1]);
            $width = $info[0] * $scale;
            $pdf->Image($logoPath, $right - $width, 15, $width, $info[1] * $scale);
        } else {
            $companyName = decode_html((string) $company->get('organizationname'));
            if ($companyName !== '') {
                $pdf->SetXY($right - 54, 15);
                $pdf->Cell(54, 10, $companyName, 0, 0, 'R', false, '', 1);
            }
        }
        $pdf->Line($margins['left'], 34, $right, 34, ['width' => .35, 'color' => [173, 195, 209]]);
        $pdf->SetY(39);
    }

    /** Create a GPX route or a waypoint for a single result. */
    private function renderGpx(array $rows): string
    {
        $xml = new XMLWriter();
        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElementNS(null, 'gpx', 'http://www.topografix.com/GPX/1/1');
        $xml->writeAttribute('version', '1.1');
        $xml->writeAttribute('creator', 'berliCRM');

        $point = 'wpt';
        if (count($rows) > 1) {
            $point = 'rtept';
            $xml->startElement('rte');
            $xml->writeElement('name', vtranslate('LBL_MAP_RESULTS', 'berlimap'));
            $xml->writeElement('desc', vtranslate('LBL_MAP_ROUTE_ORDER', 'berlimap'));
        }
        foreach ($rows as $row) {
            if (!isset($row['latitude'], $row['longitude'])) {
                throw new AppException(vtranslate('LBL_MAP_EXPORT_FAILED', 'berlimap'));
            }
            $longitude = number_format($row['longitude'], 8, '.', '');
            $xml->startElement($point);
            $xml->writeAttribute('lat', number_format($row['latitude'], 8, '.', ''));
            $xml->writeAttribute('lon', $longitude === '180.00000000' ? '-180.00000000' : $longitude);
            $xml->writeElement('name', $this->xmlText($row['name']));
            $xml->writeElement('desc', $this->xmlText(implode(', ', $this->address($row))));
            $xml->endElement();
        }
        if ($point === 'rtept') {
            $xml->endElement();
        }
        $xml->endElement();
        $xml->endDocument();
        return $xml->outputMemory();
    }

    /** Build the nonempty address lines for either export format. */
    private function address(array $row): array
    {
        return array_filter([$row['street'], trim($row['zip'] . ' ' . $row['city']), $row['country']],
            static fn($part) => trim($part) !== '');
    }

    /** Remove characters that XML 1.0 does not allow. */
    private function xmlText(string $text): string
    {
        return preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text) ?? '';
    }

}