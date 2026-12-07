<?php
declare(strict_types=1);

namespace App\Service\Publications;

use App\Model\Table\AttachmentsTable;
use Closure;
use DOMElement;
use Dompdf\Canvas;
use Dompdf\Dompdf;
use Dompdf\FontMetrics;
use Dompdf\Frame;
use Dompdf\Options;

/**
 * HTML to PDF with dompdf: a running header and footer on every page but the cover, a DRAFT
 * watermark for drafts, and page numbers in the table of contents.
 *
 * Page numbers come from two passes: the first records the page on which each element with an
 * `id` starts; the HTML is then built again with those numbers and rendered for good. The table
 * of contents keeps the same size in both passes, so the pages do not move.
 */
class PdfRenderer
{
    /**
     * @param \Closure(array<string, int>): string $html HTML for the page numbers known so far (none the first time)
     * @param array{header: string, footer: string, page: string, watermark: string|null} $page Running texts; `page` holds {0} and {1}
     * @return array{pdf: string, pages: int}
     */
    public function render(Closure $html, array $page): array
    {
        $numbers = [];
        $this->pass($html([]), $numbers);
        $dompdf = $this->pass($html($numbers), $numbers);
        $this->decorate($dompdf, $page);

        return ['pdf' => (string)$dompdf->output(), 'pages' => $dompdf->getCanvas()->get_page_count()];
    }

    /**
     * @param string $html HTML
     * @param array<string, int> $numbers Filled with id => page
     * @return \Dompdf\Dompdf
     */
    private function pass(string $html, array &$numbers): Dompdf
    {
        $dompdf = new Dompdf($this->options());
        $dompdf->setPaper('letter');
        $dompdf->loadHtml($html, 'UTF-8');
        $numbers = [];
        $dompdf->setCallbacks([[
            'event' => 'end_frame',
            'f' => function (Frame $frame, Canvas $canvas) use (&$numbers): void {
                $node = $frame->get_node();
                if ($node instanceof DOMElement && $node->hasAttribute('id')) {
                    $numbers[$node->getAttribute('id')] ??= $canvas->get_page_number();
                }
            },
        ]]);
        $dompdf->render();

        return $dompdf;
    }

    /**
     * @param \Dompdf\Dompdf $dompdf Rendered document
     * @param array{header: string, footer: string, page: string, watermark: string|null} $page Running texts
     * @return void
     */
    private function decorate(Dompdf $dompdf, array $page): void
    {
        $canvas = $dompdf->getCanvas();
        $metrics = $dompdf->getFontMetrics();
        $font = (string)$metrics->getFont('DejaVu Sans');
        $width = $canvas->get_width();
        $height = $canvas->get_height();
        $grey = [0.35, 0.35, 0.35];
        $canvas->page_script(function (int $number, int $count, Canvas $canvas, FontMetrics $metrics) use ($page, $font, $width, $height, $grey): void {
            if ($page['watermark'] !== null) {
                $size = 96;
                $text = $page['watermark'];
                $w = $metrics->getTextWidth($text, $font, $size);
                $canvas->set_opacity(0.12);
                // Rotated about its start point; the offsets in font sizes (measured) make up for
                // dompdf placing text by its top rather than its baseline.
                $diagonal = $w * M_SQRT1_2;
                $x = ($width - $diagonal) / 2 + $size * 0.32;
                $y = ($height + $diagonal) / 2 - $size * 0.83;
                $canvas->text($x, $y, $text, $font, $size, [0.75, 0.0, 0.0], 0.0, 0.0, -45.0);
                $canvas->set_opacity(1.0);
            }
            if ($number === 1) {
                return;
            }
            $margin = 54.0;
            $canvas->text($margin, 30.0, $this->fit($page['header'], $metrics, $font, 8.5, $width - 2 * $margin), $font, 8.5, $grey);
            $canvas->line($margin, 44.0, $width - $margin, 44.0, $grey, 0.5);
            $numbers = str_replace(['{0}', '{1}'], [(string)$number, (string)$count], $page['page']);
            $right = $metrics->getTextWidth($numbers, $font, 8.5);
            $canvas->text($margin, $height - 36.0, $this->fit($page['footer'], $metrics, $font, 8.5, $width - 2 * $margin - $right - 12), $font, 8.5, $grey);
            $canvas->text($width - $margin - $right, $height - 36.0, $numbers, $font, 8.5, $grey);
        });
    }

    /**
     * A running text shortened to the width available.
     *
     * @param string $text Text
     * @param \Dompdf\FontMetrics $metrics Metrics
     * @param string $font Font
     * @param float $size Size
     * @param float $width Width available
     * @return string
     */
    private function fit(string $text, FontMetrics $metrics, string $font, float $size, float $width): string
    {
        if ($metrics->getTextWidth($text, $font, $size) <= $width) {
            return $text;
        }
        while (mb_strlen($text) > 1 && $metrics->getTextWidth($text . '…', $font, $size) > $width) {
            $text = mb_substr($text, 0, -1);
        }

        return rtrim($text) . '…';
    }

    /**
     * No remote files; local images only from the attachments directory and the web root.
     *
     * @return \Dompdf\Options
     */
    private function options(): Options
    {
        $cache = TMP . 'dompdf';
        if (!is_dir($cache)) {
            mkdir($cache, 0770, true);
        }
        $options = new Options();
        $options->setIsRemoteEnabled(false);
        $options->setIsPhpEnabled(false);
        $options->setIsJavascriptEnabled(false);
        $options->setDefaultFont('DejaVu Sans');
        $options->setFontCache($cache);
        $options->setTempDir($cache);
        $options->setChroot([AttachmentsTable::directory(), WWW_ROOT]);
        $options->setDefaultMediaType('print');

        return $options;
    }
}
