<?php

namespace App\Support;

/**
 * Transforme la couleur choisie par l'établissement en nuances utilisables par l'interface.
 * Les classes Tailwind « brand-* » lisent des variables CSS : il suffit de les redéfinir.
 * La nuance 600 (fonds des boutons, texte blanc dessus) est assombrie si besoin pour rester lisible.
 */
class Branding
{
    public const DEFAULT = '#ea580c';

    /** Couleurs proposées en un clic dans les réglages. */
    public const PRESETS = [
        '#ea580c' => 'Orange', '#dc2626' => 'Rouge', '#be185d' => 'Framboise', '#7c3aed' => 'Violet',
        '#2563eb' => 'Bleu', '#0f766e' => 'Turquoise', '#15803d' => 'Vert', '#a16207' => 'Or',
        '#78350f' => 'Chocolat', '#1f2937' => 'Noir',
    ];

    public static function isValid(?string $hex): bool
    {
        return (bool) preg_match('/^#[0-9a-fA-F]{6}$/', (string) $hex);
    }

    /** @return array{50:string, 100:string, 500:string, 600:string, 700:string} */
    public static function shades(?string $hex): array
    {
        $base = self::toRgb(self::isValid($hex) ? $hex : self::DEFAULT);

        $strong = $base;
        for ($i = 0; $i < 20 && self::contrastWithWhite($strong) < 4.5; $i++) {
            $strong = self::mix($strong, [0, 0, 0], 0.08);
        }

        return [
            50 => self::toHex(self::mix($base, [255, 255, 255], 0.92)),
            100 => self::toHex(self::mix($base, [255, 255, 255], 0.82)),
            500 => self::toHex($base),
            600 => self::toHex($strong),
            700 => self::toHex(self::mix($strong, [0, 0, 0], 0.2)),
        ];
    }

    /** Déclarations CSS à placer dans un attribut style ou un bloc :root. */
    public static function cssVars(?string $hex): string
    {
        return collect(self::shades($hex))->map(fn ($color, $shade) => "--color-brand-$shade: $color;")->implode(' ');
    }

    private static function toRgb(string $hex): array
    {
        return array_map('hexdec', str_split(ltrim($hex, '#'), 2));
    }

    private static function toHex(array $rgb): string
    {
        return '#'.implode('', array_map(fn ($c) => str_pad(dechex((int) round(max(0, min(255, $c)))), 2, '0', STR_PAD_LEFT), $rgb));
    }

    private static function mix(array $color, array $with, float $amount): array
    {
        return array_map(fn ($c, $w) => $c + ($w - $c) * $amount, $color, $with);
    }

    private static function contrastWithWhite(array $rgb): float
    {
        $lum = array_map(function ($c) {
            $c /= 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, $rgb);
        $l = 0.2126 * $lum[0] + 0.7152 * $lum[1] + 0.0722 * $lum[2];

        return 1.05 / ($l + 0.05);
    }
}
