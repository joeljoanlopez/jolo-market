<?php

declare(strict_types=1);

namespace App\Receipts\Infrastructure\Reading\Ai;

use Symfony\Component\Process\Process;

/**
 * The E10.40 spike sent a JPEG (quality 85) whose long side is 1600 px at most: bigger photos
 * doubled the time without reading better. Metadata is stripped, so no location leaves the server.
 */
final readonly class ImageMagickReceiptPhotoPreparer implements ReceiptPhotoPreparer
{
    private const int TIMEOUT_SECONDS = 60;

    public function forAi(string $photo): ?string
    {
        $process = new Process(['magick', '-', '-auto-orient', '-resize', '1600x1600>', '-strip', '-quality', '85', 'jpeg:-']);
        $process->setInput($photo)->setTimeout(self::TIMEOUT_SECONDS)->run();

        return $process->isSuccessful() && '' !== $process->getOutput() ? $process->getOutput() : null;
    }
}
