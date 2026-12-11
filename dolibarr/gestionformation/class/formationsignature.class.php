<?php
/**
 * Validation d'une signature manuscrite reçue d'un navigateur (dessinée
 * au doigt ou à la souris sur un <canvas>, envoyée en data URI PNG).
 *
 * Logique pure, sans dépendance à Dolibarr (testée unitairement). Le
 * contrôle porte sur ce que le serveur peut vérifier lui-même, sans
 * faire confiance au navigateur :
 *  - format data:image/png;base64, décodage strict ;
 *  - vraie image PNG (signature binaire, dimensions plausibles) ;
 *  - taille bornée (évite de stocker n'importe quoi en base) ;
 *  - tracé non vide (si l'extension GD est disponible) ;
 *  - empreinte SHA-256 de l'image, conservée avec l'horodatage serveur
 *    et l'adresse IP comme élément de preuve.
 */

class FormationSignature
{
    /** Taille maximale de l'image décodée, en octets. */
    public const MAX_BYTES = 200000;

    /** Dimensions acceptées (pixels). */
    public const MIN_WIDTH = 100;
    public const MIN_HEIGHT = 40;
    public const MAX_DIMENSION = 3000;

    /** Nombre minimal de pixels tracés pour qu'une signature ne soit pas vide. */
    public const MIN_INK_PIXELS = 50;

    /** @var string Code d'erreur de la dernière validation ('' si valide) */
    public $error = '';

    /** @var string Image PNG décodée */
    public $png = '';

    /** @var string Image PNG en base64 (stockage) */
    public $base64 = '';

    /** @var string Empreinte SHA-256 hexadécimale de l'image */
    public $sha256 = '';

    /**
     * Valide une signature reçue en data URI.
     *
     * @param string $datauri Valeur 'data:image/png;base64,...'
     * @return bool true si valide (png, base64 et sha256 alors renseignés)
     */
    public function validate(string $datauri): bool
    {
        $this->error = '';
        $this->png = $this->base64 = $this->sha256 = '';

        $prefix = 'data:image/png;base64,';
        if (strncmp($datauri, $prefix, strlen($prefix)) !== 0) {
            return $this->fail('SignatureFormatInvalid');
        }
        $base64 = substr($datauri, strlen($prefix));
        if (strlen($base64) > (int) ceil(self::MAX_BYTES * 4 / 3) + 4) {
            return $this->fail('SignatureTooLarge');
        }
        $png = base64_decode($base64, true);
        if ($png === false || $png === '') {
            return $this->fail('SignatureFormatInvalid');
        }
        if (strlen($png) > self::MAX_BYTES) {
            return $this->fail('SignatureTooLarge');
        }
        if (strncmp($png, "\x89PNG\r\n\x1a\n", 8) !== 0) {
            return $this->fail('SignatureFormatInvalid');
        }

        $size = @getimagesizefromstring($png);
        if ($size === false || $size[2] !== IMAGETYPE_PNG) {
            return $this->fail('SignatureFormatInvalid');
        }
        [$width, $height] = $size;
        if ($width < self::MIN_WIDTH || $height < self::MIN_HEIGHT || $width > self::MAX_DIMENSION || $height > self::MAX_DIMENSION) {
            return $this->fail('SignatureFormatInvalid');
        }

        if (function_exists('imagecreatefromstring') && self::countInkPixels($png) < self::MIN_INK_PIXELS) {
            return $this->fail('SignatureEmpty');
        }

        $this->png = $png;
        $this->base64 = base64_encode($png);
        $this->sha256 = hash('sha256', $png);
        return true;
    }

    /**
     * Compte les pixels « tracés » : non transparents et non blancs.
     * Échantillonne une grille pour rester rapide sur les grandes images.
     *
     * @param string $png Image PNG
     * @return int Estimation du nombre de pixels tracés
     */
    public static function countInkPixels(string $png): int
    {
        $img = @imagecreatefromstring($png);
        if ($img === false) {
            return 0;
        }
        $width = imagesx($img);
        $height = imagesy($img);
        $step = max(1, (int) floor(sqrt(($width * $height) / 250000)));

        $ink = 0;
        for ($y = 0; $y < $height; $y += $step) {
            for ($x = 0; $x < $width; $x += $step) {
                $rgba = imagecolorsforindex($img, imagecolorat($img, $x, $y));
                $opaque = $rgba['alpha'] < 100; // 0 = opaque, 127 = transparent
                $dark = ($rgba['red'] + $rgba['green'] + $rgba['blue']) < 600;
                if ($opaque && $dark) {
                    $ink += $step * $step;
                }
            }
        }
        imagedestroy($img);
        return $ink;
    }

    /**
     * @param string $code Code d'erreur (clé de traduction)
     * @return bool false
     */
    private function fail(string $code): bool
    {
        $this->error = $code;
        return false;
    }
}
