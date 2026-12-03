<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Photos des plats : chaque image est enregistrée en deux tailles sur le disque public,
 * une grande pour la galerie plein écran et une vignette légère pour la carte (données mobiles).
 */
class ProductPhotos
{
    public const MAX = 6;

    private const SIZES = ['lg' => [1400, 82], 'sm' => [640, 78]];

    /** @return array{lg: string, sm: string} chemins sur le disque public */
    public static function store(string $sourcePath, int $establishmentId): array
    {
        $image = self::load($sourcePath);
        $webp = function_exists('imagewebp');
        $base = "products/$establishmentId/".Str::random(24);
        $paths = [];

        try {
            foreach (self::SIZES as $size => [$max, $quality]) {
                $resized = self::fit($image, $max);
                ob_start();
                $webp ? imagewebp($resized, null, $quality) : imagejpeg($resized, null, $quality);
                $bytes = ob_get_clean();
                if ($resized !== $image) {
                    imagedestroy($resized);
                }
                $paths[$size] = "$base-$size.".($webp ? 'webp' : 'jpg');
                Storage::disk('public')->put($paths[$size], $bytes);
            }
        } finally {
            imagedestroy($image);
        }

        return $paths;
    }

    /** @param  list<array{lg?: string, sm?: string}>|null  $photos */
    public static function delete(?array $photos): void
    {
        $paths = collect($photos ?? [])->flatMap(fn ($p) => array_values((array) $p))->filter()->unique()->all();
        if ($paths) {
            Storage::disk('public')->delete($paths);
        }
    }

    private static function load(string $path): \GdImage
    {
        $data = @file_get_contents($path);
        $image = $data !== false ? @imagecreatefromstring($data) : false;
        if (! $image) {
            throw new RuntimeException('Image illisible.');
        }

        // Photos de téléphone : l'orientation est souvent dans les données EXIF, pas dans les pixels.
        $orientation = function_exists('exif_read_data') ? (@exif_read_data($path)['Orientation'] ?? 1) : 1;
        $angle = [3 => 180, 6 => -90, 8 => 90][$orientation] ?? 0;
        if ($angle) {
            $rotated = imagerotate($image, $angle, 0);
            imagedestroy($image);
            $image = $rotated;
        }

        return $image;
    }

    private static function fit(\GdImage $image, int $max): \GdImage
    {
        $w = imagesx($image);
        $h = imagesy($image);
        $ratio = min(1, $max / max($w, $h));
        if ($ratio >= 1) {
            return $image;
        }
        $nw = (int) round($w * $ratio);
        $nh = (int) round($h * $ratio);
        $out = imagecreatetruecolor($nw, $nh);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagecopyresampled($out, $image, 0, 0, 0, 0, $nw, $nh, $w, $h);

        return $out;
    }
}
