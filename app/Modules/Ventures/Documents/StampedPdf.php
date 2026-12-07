<?php

namespace App\Modules\Ventures\Documents;

use setasign\Fpdi\Fpdi;

/** FPDI with a rotated-text helper for the diagonal mark. Sizes are in millimetres. */
class StampedPdf extends Fpdi
{
    public function stamp(string $line, float $width, float $height): void
    {
        // Top and bottom lines.
        $this->SetFont('Helvetica', '', 7);
        $this->SetTextColor(110, 110, 110);
        $this->Text(6, 5, $line);
        $this->Text(6, $height - 3, $line);

        // Large light diagonal mark across the middle of the page.
        $size = max(10, min(28, $width / 14));
        $this->SetFont('Helvetica', 'B', $size);
        $this->SetTextColor(215, 215, 215);
        $mark = substr(strstr($line, ' on ', true) ?: $line, 0, 70);
        $angle = rad2deg(atan2($height, $width));
        $textWidth = $this->GetStringWidth($mark);
        $cx = $width / 2;
        $cy = $height / 2;
        $this->rotated($angle, $cx, $cy, fn () => $this->Text($cx - $textWidth / 2, $cy, $mark));
    }

    /** @param callable(): void $draw */
    private function rotated(float $angle, float $x, float $y, callable $draw): void
    {
        $radians = deg2rad($angle);
        $cos = cos($radians);
        $sin = sin($radians);
        $cx = $x * $this->k;
        $cy = ($this->h - $y) * $this->k;
        $this->_out(sprintf('q %.5F %.5F %.5F %.5F %.2F %.2F cm 1 0 0 1 %.2F %.2F cm', $cos, $sin, -$sin, $cos, $cx, $cy, -$cx, -$cy));
        $draw();
        $this->_out('Q');
    }
}
