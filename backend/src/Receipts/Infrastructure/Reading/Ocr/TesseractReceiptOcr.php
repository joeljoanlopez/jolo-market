<?php

declare(strict_types=1);

namespace App\Receipts\Infrastructure\Reading\Ocr;

use Symfony\Component\Process\Process;

/**
 * Reads the text of a receipt photo with Tesseract (PD-62). The preprocessing comes from the
 * E10.1 spike: grayscale, 2000 px wide and a local adaptive threshold, which copes with crumpled
 * paper and shadows far better than the raw photo or a global threshold.
 */
final readonly class TesseractReceiptOcr implements ReceiptOcr
{
    private const int TIMEOUT_SECONDS = 120;

    public function text(string $photo): ?string
    {
        $directory = sys_get_temp_dir().'/receipt-ocr-'.bin2hex(random_bytes(8));
        if (!mkdir($directory, 0700)) {
            return null;
        }

        try {
            file_put_contents($directory.'/photo', $photo);
            $prepared = new Process(['magick', $directory.'/photo', '-auto-orient', '-colorspace', 'Gray', '-resize', '2000x', '-lat', '40x40-8%', $directory.'/prepared.png']);
            $prepared->setTimeout(self::TIMEOUT_SECONDS)->run();
            if (!$prepared->isSuccessful()) {
                return null;
            }

            $ocr = new Process(['tesseract', $directory.'/prepared.png', 'stdout', '-l', 'spa+cat', '--psm', '4']);
            $ocr->setTimeout(self::TIMEOUT_SECONDS)->run();

            return $ocr->isSuccessful() ? $ocr->getOutput() : null;
        } finally {
            foreach (glob($directory.'/*') ?: [] as $file) {
                unlink($file);
            }
            rmdir($directory);
        }
    }
}
