<?php

namespace App\Modules\Ventures\Documents;

use App\Models\User;
use App\Modules\Ventures\Models\Document;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use setasign\Fpdi\PdfParser\StreamReader;

/**
 * Stamps data-room downloads with the investor's name, email and the time.
 *
 * - PDFs: a line at the top and bottom of every page, and a large diagonal mark across it.
 * - PNG and JPEG images: the same line in a bar along the bottom, and a repeated faint mark.
 * - Other files (Word, Excel, PowerPoint) cannot be stamped safely; they are renamed for the
 *   investor instead. Every download is logged either way.
 *
 * PDFs that use newer compression (PDF 1.5 object streams) are first rewritten with qpdf when it
 * is installed. If a PDF still cannot be read, the file is sent renamed and the log records that
 * it was not stamped.
 */
class StampWatermarker implements Watermarker
{
    public function apply(Document $document, string $contents, User $viewer, CarbonInterface $at): Watermarked
    {
        $line = self::line($viewer, $at);
        $fileName = self::fileName($document->original_name, $viewer, $at);
        $extension = strtolower(pathinfo($document->original_name, PATHINFO_EXTENSION));

        $stamped = match (true) {
            $extension === 'pdf' || $document->mime_type === 'application/pdf' => $this->pdf($contents, $line),
            in_array($extension, ['png', 'jpg', 'jpeg'], true) => $this->image($contents, $line, $extension),
            default => null,
        };

        return new Watermarked($stamped ?? $contents, $fileName, $stamped !== null);
    }

    public static function line(User $viewer, CarbonInterface $at): string
    {
        return 'Confidential - shared with '.$viewer->name.' <'.$viewer->email.'> on '
            .$at->copy()->setTimezone((string) config('app.timezone'))->format('j M Y H:i T').' - Grassroots Enterprise';
    }

    /** "Pitch deck.pdf" becomes "Pitch deck - for Thandi Mokoena 2027-02-01.pdf". */
    public static function fileName(string $original, User $viewer, CarbonInterface $at): string
    {
        $extension = pathinfo($original, PATHINFO_EXTENSION);
        $base = pathinfo($original, PATHINFO_FILENAME);
        $who = trim((string) preg_replace('/[^\pL\pN ._-]+/u', '', $viewer->name));

        return Str::limit($base, 120, '').' - for '.Str::limit($who, 60, '').' '.$at->format('Y-m-d').($extension !== '' ? '.'.$extension : '');
    }

    private function pdf(string $contents, string $line): ?string
    {
        $stamped = $this->stampPdf($contents, $line);
        if ($stamped !== null) {
            return $stamped;
        }

        $rewritten = $this->rewriteWithQpdf($contents);

        return $rewritten === null ? null : $this->stampPdf($rewritten, $line);
    }

    private function stampPdf(string $contents, string $line): ?string
    {
        try {
            $pdf = new StampedPdf;
            $pdf->SetAutoPageBreak(false);
            $pages = $pdf->setSourceFile(StreamReader::createByString($contents));
            $text = self::latin1($line);

            for ($i = 1; $i <= $pages; $i++) {
                $template = $pdf->importPage($i);
                /** @var array{width: float, height: float, orientation: string} $size */
                $size = $pdf->getTemplateSize($template);
                $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                $pdf->useTemplate($template);
                $pdf->stamp($text, $size['width'], $size['height']);
            }

            return $pdf->Output('S');
        } catch (\Throwable $e) {
            Log::info('PDF watermark: could not read the file.', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /** Rewrites a PDF without object streams so it can be read. Only when qpdf is installed. */
    private function rewriteWithQpdf(string $contents): ?string
    {
        $binary = (string) config('ventures.watermark.qpdf', '/usr/bin/qpdf');
        if ($binary === '' || ! is_executable($binary)) {
            return null;
        }

        $in = tempnam(sys_get_temp_dir(), 'wm-in');
        $out = tempnam(sys_get_temp_dir(), 'wm-out');
        try {
            file_put_contents($in, $contents);
            // Exit code 3 means "succeeded with warnings".
            $result = Process::timeout(30)->run([$binary, '--object-streams=disable', '--decrypt', $in, $out]);

            return in_array($result->exitCode(), [0, 3], true) && filesize($out) > 0 ? (string) file_get_contents($out) : null;
        } finally {
            @unlink($in);
            @unlink($out);
        }
    }

    private function image(string $contents, string $line, string $extension): ?string
    {
        if (! function_exists('imagecreatefromstring')) {
            return null;
        }
        $image = @imagecreatefromstring($contents);
        if ($image === false) {
            return null;
        }

        $width = imagesx($image);
        $height = imagesy($image);
        imagealphablending($image, true);
        $font = $width >= 900 ? 5 : ($width >= 500 ? 3 : 2);
        $charWidth = imagefontwidth($font);
        $charHeight = imagefontheight($font);

        // Faint repeated mark across the picture.
        $faint = (int) imagecolorallocatealpha($image, 128, 128, 128, 95);
        $short = self::latin1(Str::before($line, ' on '));
        for ($y = $charHeight; $y < $height; $y += $charHeight * 6) {
            $offset = intdiv($y, $charHeight * 6) % 2 === 0 ? 0 : $charWidth * 8;
            for ($x = -$offset; $x < $width; $x += $charWidth * (mb_strlen($short) + 6)) {
                imagestring($image, $font, $x, $y, $short, $faint);
            }
        }

        // Solid bar along the bottom with the full line.
        $bar = $charHeight + 8;
        $dark = (int) imagecolorallocatealpha($image, 20, 20, 20, 30);
        $white = (int) imagecolorallocate($image, 255, 255, 255);
        imagefilledrectangle($image, 0, $height - $bar, $width, $height, $dark);
        imagestring($image, $font, 6, $height - $bar + 4, self::latin1($line), $white);

        ob_start();
        if ($extension === 'png') {
            imagesavealpha($image, true);
            imagepng($image);
        } else {
            imagejpeg($image, null, 90);
        }

        return (string) ob_get_clean();
    }

    /** The PDF core fonts and GD's built-in fonts only cover Latin-1. */
    private static function latin1(string $text): string
    {
        $converted = @iconv('UTF-8', 'windows-1252//TRANSLIT', $text);

        return $converted === false ? (string) preg_replace('/[^\x20-\x7E]/', '?', $text) : $converted;
    }
}
