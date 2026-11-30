<?php

namespace App\Support;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Encoder\Encoder;
use Illuminate\Support\Facades\Storage;

/**
 * QR code en PNG dessiné avec GD à partir de la matrice : léger (quelques Ko) et net à l'impression,
 * là où le SVG intégré dans DomPDF pèse plusieurs centaines de Ko par étiquette.
 */
class QrImage
{
    /** @return string data URI PNG */
    public static function dataUri(string $content, string $hex = '#111111', int $scale = 12, int $quietZone = 0): string
    {
        $matrix = Encoder::encode($content, ErrorCorrectionLevel::M(), 'UTF-8')->getMatrix();
        $size = $matrix->getWidth();
        $pixels = ($size + 2 * $quietZone) * $scale;

        $image = imagecreatetruecolor($pixels, $pixels);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        [$r, $g, $b] = array_map('hexdec', str_split(ltrim($hex, '#'), 2));
        $ink = imagecolorallocate($image, $r, $g, $b);

        for ($y = 0; $y < $size; $y++) {
            for ($x = 0; $x < $size; $x++) {
                if ($matrix->get($x, $y) === 1) {
                    $px = ($x + $quietZone) * $scale;
                    $py = ($y + $quietZone) * $scale;
                    imagefilledrectangle($image, $px, $py, $px + $scale - 1, $py + $scale - 1, $ink);
                }
            }
        }

        ob_start();
        imagepng($image, null, 9);
        $png = ob_get_clean();

        return 'data:image/png;base64,'.base64_encode($png);
    }

    /**
     * Image du disque public réduite et intégrée en base64 (logo, photo de couverture),
     * pour que DomPDF n'ait rien à télécharger et que le PDF reste léger.
     */
    public static function fromStorage(?string $path, int $maxWidth, bool $keepAlpha = false, ?float $ratio = null): ?string
    {
        if (! $path || ! Storage::disk('public')->exists($path)) {
            return null;
        }
        $source = @imagecreatefromstring(Storage::disk('public')->get($path));
        if (! $source) {
            return null;
        }
        $w = imagesx($source);
        $h = imagesy($source);
        $sx = $sy = 0;
        if ($ratio) { // recadrage centré au format voulu (largeur / hauteur)
            if ($w / $h > $ratio) {
                $sx = (int) (($w - $h * $ratio) / 2);
                $w = (int) ($h * $ratio);
            } else {
                $sy = (int) (($h - $w / $ratio) / 2);
                $h = (int) ($w / $ratio);
            }
        }
        $scale = min(1, $maxWidth / $w);
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));

        $image = imagecreatetruecolor($nw, $nh);
        if ($keepAlpha) {
            imagealphablending($image, false);
            imagesavealpha($image, true);
            imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
        }
        imagecopyresampled($image, $source, 0, 0, $sx, $sy, $nw, $nh, $w, $h);

        ob_start();
        $keepAlpha ? imagepng($image, null, 9) : imagejpeg($image, null, 85);
        $data = ob_get_clean();

        return 'data:image/'.($keepAlpha ? 'png' : 'jpeg').';base64,'.base64_encode($data);
    }
}
