<?php

use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 2) . '/include/InventoryPdfGenerator.php';

class InventoryPdfGeneratorProbeDocument extends InventoryPdfDocument
{
    public $templatePages = array();

    public function useTemplate($template, $x = 0, $y = 0, $width = null, $height = null, $adjustPageSize = false)
    {
        $this->templatePages[] = $this->PageNo();
        return parent::useTemplate($template, $x, $y, $width, $height, $adjustPageSize);
    }
}
final class InventoryPdfGeneratorTest extends TestCase
{
    private $temporaryDirectory;

    protected function setUp(): void
    {
        $this->temporaryDirectory = sys_get_temp_dir() . '/berlicrm-pdf-' . bin2hex(random_bytes(6));
        mkdir($this->temporaryDirectory, 0700, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->temporaryDirectory . '/*') ?: array() as $file) {
            unlink($file);
        }
        rmdir($this->temporaryDirectory);
    }

    public function testProductDetailMaskPreservesLegacyBitValues(): void
    {
        $settings = array('gprodname' => 'true', 'gproddes' => 'false', 'gprodcom' => 'true');
        $this->assertSame(5, InventoryPdfGenerator::productDetailMask($settings, 'gprod'));
    }

    public function testFirstAndContinuationTemplatesAreAppliedToExpectedPages(): void
    {
        $first = $this->createLetterhead('first.pdf', 'FIRST');
        $continuation = $this->createLetterhead('continuation.pdf', 'CONTINUATION');
        $pdf = new InventoryPdfGeneratorProbeDocument('P', 'mm', 'A4', true, 'UTF-8');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->configureLetterheads(array(
            'first' => array('path' => $first),
            'continuation' => array('path' => $continuation),
        ));

        for ($page = 1; $page <= 3; ++$page) {
            $pdf->AddPage();
            $pdf->Text(20, 20, 'CONTENT ' . $page);
        }

        $this->assertSame(array(1, 2, 3), $pdf->templatePages);
        $this->assertSame(3, $pdf->getNumPages());
        $content = $pdf->Output('inventory.pdf', 'S');
        $this->assertSame('%PDF-', substr($content, 0, 5));
    }

    public function testMissingContinuationTemplateLeavesLaterPagesPlain(): void
    {
        $pdf = new InventoryPdfGeneratorProbeDocument('P', 'mm', 'A4', true, 'UTF-8');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->configureLetterheads(array('first' => array('path' => $this->createLetterhead('first.pdf', 'FIRST'))));
        $pdf->AddPage();
        $pdf->AddPage();

        $this->assertSame(array(1), $pdf->templatePages);
    }

    public function testEmptyConfigurationAddsNoBackground(): void
    {
        $pdf = new InventoryPdfGeneratorProbeDocument('P', 'mm', 'A4', true, 'UTF-8');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->configureLetterheads(array());
        $pdf->AddPage();

        $this->assertSame(array(), $pdf->templatePages);
        $this->assertSame('%PDF-', substr($pdf->Output('inventory.pdf', 'S'), 0, 5));
    }

    public function testMultiPageLetterheadIsRejectedWithoutBlockingOutput(): void
    {
        $pdf = new InventoryPdfGeneratorProbeDocument('P', 'mm', 'A4', true, 'UTF-8');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->configureLetterheads(array(
            'first' => array('path' => $this->createLetterhead('two-pages.pdf', 'LETTER', 'P', 2)),
        ));
        $pdf->AddPage();

        $this->assertSame(array(), $pdf->templatePages);
        $this->assertSame('%PDF-', substr($pdf->Output('inventory.pdf', 'S'), 0, 5));
    }

    public function testMismatchedPageSizeFailsOpen(): void
    {
        $pdf = new InventoryPdfGeneratorProbeDocument('P', 'mm', 'A4', true, 'UTF-8');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->configureLetterheads(array('first' => array('path' => $this->createLetterhead('letter.pdf', 'LETTER', 'L'))));
        $pdf->AddPage();
        $pdf->Text(20, 20, 'CONTENT');

        $this->assertSame(array(), $pdf->templatePages);
        $this->assertSame('%PDF-', substr($pdf->Output('inventory.pdf', 'S'), 0, 5));
    }

    public function testClosingTextFitsWithoutAddingAPageAndBlankTextDoesNotMoveTheCursor(): void
    {
        $pdf = $this->createClosingTextDocument();
        $pdf->AddPage();
        $height = max(5, $pdf->getStringHeight(180, 'Closing line', true));
        $bottom = $pdf->getPageHeight() - $pdf->getBreakMargin();
        $pdf->writeClosingText('Closing line', 180, 5, $bottom - $height);
        $this->assertSame(1, $pdf->getNumPages());
        $this->assertEqualsWithDelta($bottom, $pdf->GetY(), 0.01);
        $pdf->writeClosingText("  \n", 180, 5, $bottom + 10);
        $this->assertSame(1, $pdf->getNumPages());
        $this->assertEqualsWithDelta($bottom, $pdf->GetY(), 0.01);
    }

    public function testClosingTextMovesIntactToTheContinuationLetterhead(): void
    {
        $pdf = $this->createClosingTextDocument([
            'first' => ['path' => $this->createLetterhead('first.pdf', 'FIRST'), 'footer_height_mm' => 42],
            'continuation' => ['path' => $this->createLetterhead('next.pdf', 'NEXT'), 'footer_height_mm' => 54],
        ]);
        $pdf->AddPage();
        $this->assertEquals(47, $pdf->getBreakMargin());
        $pdf->writeClosingText("First closing line\nSecond closing line\nLast closing line", 180, 5, 245);
        $this->assertSame(2, $pdf->getNumPages());
        $this->assertEqualsWithDelta(27 + $pdf->getStringHeight(180, "First closing line\nSecond closing line\nLast closing line", true), $pdf->GetY(), 0.01);
        $this->assertSame([1, 2], $pdf->templatePages);
        $this->assertEquals(47, $pdf->getBreakMargin(1));
        $this->assertEquals(59, $pdf->getBreakMargin(2));
        $this->assertStringStartsWith('%PDF-', $pdf->Output('closing.pdf', 'S'));
    }

    public function testClosingTextLongerThanOnePageSplitsAtTheContinuationMargin(): void
    {
        $pdf = $this->createClosingTextDocument([
            'first' => ['path' => $this->createLetterhead('first.pdf', 'FIRST')],
            'continuation' => ['path' => $this->createLetterhead('next.pdf', 'NEXT'), 'footer_height_mm' => 65],
        ]);
        $pdf->AddPage();
        $this->assertEquals(35, $pdf->getBreakMargin());
        $pdf->writeClosingText(implode("\n", array_fill(0, 70, 'Closing line')), 180, 5, 250);
        $this->assertSame(3, $pdf->getNumPages());
        $this->assertSame([1, 2, 3], $pdf->templatePages);
        $this->assertEquals(70, $pdf->getBreakMargin(2));
        $this->assertEquals(70, $pdf->getBreakMargin(3));
        $this->assertLessThanOrEqual($pdf->getPageHeight() - 70, $pdf->GetY());
    }

    public function testPlainContinuationRestoresTheStandardBottomMargin(): void
    {
        $pdf = $this->createClosingTextDocument([
            'first' => ['path' => $this->createLetterhead('first.pdf', 'FIRST'), 'footer_height_mm' => 65],
        ]);
        $pdf->AddPage();
        $pdf->writeClosingText("Closing line\nLast closing line", 180, 5, 223);
        $this->assertSame(2, $pdf->getNumPages());
        $this->assertSame([1], $pdf->templatePages);
        $this->assertEquals(30, $pdf->getBreakMargin());
    }

    public function testLongCellStartingOnFirstPageUsesContinuationLetterheadAndMargins(): void
    {
        $pdf = $this->createClosingTextDocument([
            'first' => ['path' => $this->createLetterhead('first.pdf', 'FIRST'), 'footer_height_mm' => 35],
            'continuation' => [
                'path' => $this->createLetterhead('next.pdf', 'NEXT'),
                'top_margin_mm' => 55,
                'footer_height_mm' => 65,
            ],
        ]);
        $pdf->AddPage();
        $pdf->MultiCell(180, 5, implode("\n", array_fill(0, 100, 'Body line')));

        $this->assertGreaterThan(1, $pdf->getNumPages());
        $this->assertSame(range(1, $pdf->getNumPages()), $pdf->templatePages);
        $this->assertEquals(40, $pdf->getBreakMargin(1));
        $this->assertEquals(70, $pdf->getBreakMargin(2));
        $this->assertEquals(55, $pdf->getPageDimensions(2)['tm']);
        $this->assertStringStartsWith('%PDF-', $pdf->Output('long-cell.pdf', 'S'));
    }

    public function testFooterHeightAllowsBlankZeroAndUpperLimit(): void
    {
        $this->assertNull(InventoryPdfLetterheadSettings::normalizeFooterHeight(''));
        $this->assertSame(0, InventoryPdfLetterheadSettings::normalizeFooterHeight('0'));
        $this->assertSame(100, InventoryPdfLetterheadSettings::normalizeFooterHeight(100));
        foreach ([-1, 101, '4.5', ['5']] as $invalid) {
            try {
                InventoryPdfLetterheadSettings::normalizeFooterHeight($invalid);
                $this->fail('Invalid footer height was accepted.');
            } catch (InvalidArgumentException $error) {
                $this->assertSame('LBL_LETTERHEAD_FOOTER_HEIGHT_INVALID', $error->getMessage());
            }
        }
    }

    public function testTopMarginAllowsBlankZeroAndUpperLimit(): void
    {
        $this->assertNull(InventoryPdfLetterheadSettings::normalizeTopMargin(''));
        $this->assertSame(0, InventoryPdfLetterheadSettings::normalizeTopMargin('0'));
        $this->assertSame(100, InventoryPdfLetterheadSettings::normalizeTopMargin(100));
        foreach ([-1, 101, '4.5', ['5']] as $invalid) {
            try {
                InventoryPdfLetterheadSettings::normalizeTopMargin($invalid);
                $this->fail('Invalid top margin was accepted.');
            } catch (InvalidArgumentException $error) {
                $this->assertSame('LBL_LETTERHEAD_TOP_MARGIN_INVALID', $error->getMessage());
            }
        }
    }

    public function testContinuationMarginAppliesToAutomaticBreaksAndIsRestoredWhenRevisitingPages(): void
    {
        $pdf = $this->createClosingTextDocument([
            'first' => [
                'path' => $this->createLetterhead('first.pdf', 'FIRST'),
                'top_margin_mm' => 80,
            ],
            'continuation' => [
                'path' => $this->createLetterhead('next.pdf', 'NEXT'),
                'top_margin_mm' => 65,
                'footer_height_mm' => 55,
            ],
        ]);
        $pdf->AddPage();
        $this->assertSame(80.0, $pdf->getLetterheadContentStartY(45));
        $this->assertEquals(27, $pdf->getMargins()['top']);

        $pdf->SetY(265);
        $pdf->MultiCell(180, 5, 'Text on the next page');
        $this->assertSame(2, $pdf->getPage());
        $this->assertSame(65.0, $pdf->getLetterheadContentStartY(5));
        $this->assertGreaterThan(65, $pdf->GetY());
        $this->assertLessThan(75, $pdf->GetY());
        $this->assertEquals(60, $pdf->getBreakMargin());

        $pdf->setPage(1, true);
        $this->assertEquals(27, $pdf->GetY());
        $pdf->AddPage();
        $this->assertEquals(65, $pdf->GetY());
        $this->assertSame([1, 2], $pdf->templatePages);
    }

    public function testMismatchedContinuationDoesNotReserveATopMargin(): void
    {
        $pdf = $this->createClosingTextDocument([
            'continuation' => [
                'path' => $this->createLetterhead('next.pdf', 'NEXT'),
                'top_margin_mm' => 65,
            ],
        ]);
        $pdf->AddPage();
        $this->assertSame(45.0, $pdf->getLetterheadContentStartY(45));
        $pdf->AddPage();
        $this->assertEquals(65, $pdf->GetY());
        $pdf->AddPage('L', 'A4');
        $this->assertEquals(27, $pdf->GetY());
        $this->assertSame(5.0, $pdf->getLetterheadContentStartY(5));
        $this->assertSame([2], $pdf->templatePages);
    }

    private function createClosingTextDocument(array $letterheads = []): InventoryPdfGeneratorProbeDocument
    {
        $pdf = new InventoryPdfGeneratorProbeDocument('P', 'mm', 'A4', true, 'UTF-8');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(15, 27, 15);
        $pdf->SetAutoPageBreak(true, 30);
        $pdf->SetFont('helvetica', '', 11);
        $pdf->configureLetterheads($letterheads);
        return $pdf;
    }

    private function createLetterhead($filename, $text, $orientation = 'P', $pages = 1)
    {
        $path = $this->temporaryDirectory . '/' . $filename;
        $pdf = new TCPDF($orientation, 'mm', 'A4', true, 'UTF-8');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        for ($page = 1; $page <= $pages; ++$page) {
            $pdf->AddPage();
            $pdf->SetFont('helvetica', 'B', 12);
            $pdf->Text(10, 10, $text . ' ' . $page);
        }
        $pdf->Output($path, 'F');
        return $path;
    }
}
