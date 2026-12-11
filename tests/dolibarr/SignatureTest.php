<?php
use PHPUnit\Framework\TestCase;

require_once GF_MODULE_DIR . '/class/formationsignature.class.php';

/**
 * @covers FormationSignature
 * @requires extension gd
 */
class SignatureTest extends TestCase
{
    /**
     * Data URI d'un PNG fond blanc, avec ou sans trait.
     */
    private static function pngDataUri(int $width = 600, int $height = 200, bool $withStroke = true): string
    {
        $img = imagecreatetruecolor($width, $height);
        imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
        if ($withStroke) {
            imagesetthickness($img, 4);
            $black = imagecolorallocate($img, 20, 20, 60);
            imageline($img, 20, $height - 40, (int) ($width * 0.4), 30, $black);
            imageline($img, (int) ($width * 0.4), 30, $width - 20, $height - 30, $black);
        }
        ob_start();
        imagepng($img);
        imagedestroy($img);
        return 'data:image/png;base64,' . base64_encode(ob_get_clean());
    }

    public function testValidSignature(): void
    {
        $sig = new FormationSignature();
        $uri = self::pngDataUri();

        $this->assertTrue($sig->validate($uri), $sig->error);
        $this->assertSame('', $sig->error);
        $this->assertSame(substr($uri, 22), $sig->base64);
        $this->assertSame(hash('sha256', base64_decode(substr($uri, 22))), $sig->sha256);
        $this->assertSame(64, strlen($sig->sha256));
    }

    public function testTransparentBackgroundSignatureIsAccepted(): void
    {
        $img = imagecreatetruecolor(400, 150);
        imagesavealpha($img, true);
        imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
        imagesetthickness($img, 3);
        imageline($img, 10, 10, 390, 140, imagecolorallocate($img, 0, 0, 0));
        ob_start();
        imagepng($img);
        $uri = 'data:image/png;base64,' . base64_encode(ob_get_clean());

        $this->assertTrue((new FormationSignature())->validate($uri));
    }

    public function testEmptyCanvasIsRefused(): void
    {
        $sig = new FormationSignature();

        $this->assertFalse($sig->validate(self::pngDataUri(600, 200, false)));
        $this->assertSame('SignatureEmpty', $sig->error);
        $this->assertSame('', $sig->base64);
    }

    public function testFullyTransparentCanvasIsRefused(): void
    {
        $img = imagecreatetruecolor(400, 150);
        imagesavealpha($img, true);
        imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
        ob_start();
        imagepng($img);
        $uri = 'data:image/png;base64,' . base64_encode(ob_get_clean());

        $sig = new FormationSignature();
        $this->assertFalse($sig->validate($uri));
        $this->assertSame('SignatureEmpty', $sig->error);
    }

    /**
     * @dataProvider invalidFormats
     */
    public function testInvalidFormatsAreRefused(string $value, string $expected): void
    {
        $sig = new FormationSignature();

        $this->assertFalse($sig->validate($value));
        $this->assertSame($expected, $sig->error);
    }

    public function invalidFormats(): array
    {
        $jpeg = imagecreatetruecolor(300, 100);
        ob_start();
        imagejpeg($jpeg);
        $jpegbytes = ob_get_clean();

        return [
            'vide'                  => ['', 'SignatureFormatInvalid'],
            'pas une data URI'      => ['https://example.com/a.png', 'SignatureFormatInvalid'],
            'type JPEG annoncé'     => ['data:image/jpeg;base64,' . base64_encode($jpegbytes), 'SignatureFormatInvalid'],
            'JPEG déguisé en PNG'   => ['data:image/png;base64,' . base64_encode($jpegbytes), 'SignatureFormatInvalid'],
            'base64 invalide'       => ['data:image/png;base64,@@@###', 'SignatureFormatInvalid'],
            'PNG tronqué'           => ['data:image/png;base64,' . base64_encode("\x89PNG\r\n\x1a\n"), 'SignatureFormatInvalid'],
            'script'                => ['data:image/png;base64,' . base64_encode('<script>alert(1)</script>'), 'SignatureFormatInvalid'],
        ];
    }

    public function testTooSmallImageIsRefused(): void
    {
        $sig = new FormationSignature();

        $this->assertFalse($sig->validate(self::pngDataUri(50, 20)));
        $this->assertSame('SignatureFormatInvalid', $sig->error);
    }

    public function testOversizedPayloadIsRefused(): void
    {
        $sig = new FormationSignature();
        $huge = 'data:image/png;base64,' . base64_encode(str_repeat('A', FormationSignature::MAX_BYTES + 10));

        $this->assertFalse($sig->validate($huge));
        $this->assertSame('SignatureTooLarge', $sig->error);
    }

    public function testStateIsResetBetweenValidations(): void
    {
        $sig = new FormationSignature();
        $sig->validate(self::pngDataUri());
        $sig->validate('nope');

        $this->assertSame('', $sig->sha256);
        $this->assertSame('SignatureFormatInvalid', $sig->error);
    }
}
