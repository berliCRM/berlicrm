<?php
/*+***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0.
 *************************************************************************************/
require_once 'include/InventoryPdfGenerator.php';

/** Render the selected first/continuation backgrounds without changing configuration. */
class Pdfsettings_LetterheadPreview_Model
{
    public static function create(array $first, array $continuation, array $labels)
    {
        $pdf = new class('P', 'mm', 'A4', true, 'UTF-8') extends InventoryPdfDocument {
            public function Error($message) { throw new RuntimeException($message); }
        };
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(0, 0, 0);
        $pdf->SetAutoPageBreak(false, 0);
        $pdf->SetCreator('berliCRM');
        $pdf->SetTitle($labels['title']);
        $pdf->configureLetterheads(array('first' => $first, 'continuation' => $continuation));
        $fallback = !empty($first['path']) ? $first : $continuation;
        foreach (array('first' => $first, 'continuation' => $continuation) as $slot => $document) {
            $size = !empty($document['path']) ? $document : $fallback;
            $width = !empty($size['width']) ? (float)$size['width'] : 210.0;
            $height = !empty($size['height']) ? (float)$size['height'] : 297.0;
            $pdf->AddPage($width > $height ? 'L' : 'P', array($width, $height));
            if (empty($document['path'])) {
                $pdf->SetFont('helvetica', '', 11);
                $pdf->SetTextColor(100, 100, 100);
                $pdf->SetXY(20, $height / 2 - 10);
                $pdf->MultiCell($width - 40, 6, $labels[$slot . '_empty'], 0, 'C');
            }
        }
        return $pdf->Output('briefbogen-vorschau.pdf', 'S');
    }
}
