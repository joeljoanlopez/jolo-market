<?php

declare(strict_types=1);

namespace App\Tests\Integration\Receipts\Infrastructure\Reading;

use App\Receipts\Infrastructure\Reading\Ai\ImageMagickReceiptPhotoPreparer;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Runs the real ImageMagick of the php image (E10.40: the AI gets a JPEG of 1600 px at most).
 */
final class ImageMagickReceiptPhotoPreparerTest extends TestCase
{
    private const string FIXTURES = __DIR__.'/../../../../Fixtures/Receipts/';

    #[Test]
    public function it_reduces_a_big_photo_to_a_jpeg_of_1600_px_at_most(): void
    {
        $prepared = (new ImageMagickReceiptPhotoPreparer())->forAi((string) file_get_contents(self::FIXTURES.'aldi.jpg'));

        self::assertNotNull($prepared);
        $size = getimagesizefromstring($prepared);
        self::assertNotFalse($size);
        self::assertSame('image/jpeg', $size['mime']);
        self::assertSame(1600, max($size[0], $size[1]));
    }

    #[Test]
    public function it_never_enlarges_a_small_image(): void
    {
        $prepared = (new ImageMagickReceiptPhotoPreparer())->forAi((string) file_get_contents(self::FIXTURES.'bonpreu.png'));

        self::assertNotNull($prepared);
        $size = getimagesizefromstring($prepared);
        self::assertNotFalse($size);
        self::assertSame([420, 969, 'image/jpeg'], [$size[0], $size[1], $size['mime']]);
    }

    #[Test]
    public function a_file_that_is_not_an_image_cannot_be_prepared(): void
    {
        self::assertNull((new ImageMagickReceiptPhotoPreparer())->forAi('not an image'));
    }
}
