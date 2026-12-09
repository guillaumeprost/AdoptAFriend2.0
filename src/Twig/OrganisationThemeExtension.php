<?php

namespace App\Twig;

use App\Entity\Organisation;
use Twig\Attribute\AsTwigFunction;

/**
 * The association's color on its page: organisation_theme(organisation) gives the
 * CSS variables of a style attribute, or "" without a color (the site's sage then).
 *
 * Any color can be chosen, so every shade derived from it is adjusted until text
 * on it, or it as text, stays readable (WCAG AA, contrast 4.5:1):
 * --org-accent       the color itself, for what carries no text (bands, logo ring)
 * --org-accent-fill  the color under text (buttons): darkened or lightened if needed
 * --org-on-accent    text on --org-accent-fill: white or dark, whichever reads better
 * --org-accent-ink   the color as text on a light background (darkened if needed)
 * --org-accent-ink-dark  the same on the dark theme (lightened if needed)
 * --org-accent-soft  a light tint, for backgrounds
 * --org-accent-deep  a dark shade under the banner's white text
 */
final class OrganisationThemeExtension
{
    private const array LIGHT = [255, 255, 255];
    private const array DARK = [22, 28, 24];      // --surface of the dark theme
    private const array DARK_TEXT = [38, 49, 42];  // --on-peach, the site's dark text
    private const float AA = 4.5;

    #[AsTwigFunction('organisation_theme')]
    public function theme(Organisation $organisation): string
    {
        $accent = self::parse($organisation->getColor());
        if ($accent === null) {
            return '';
        }

        $onAccent = self::contrast($accent, self::LIGHT) >= self::contrast($accent, self::DARK_TEXT) ? self::LIGHT : self::DARK_TEXT;
        // Mid-tones (grey, magenta…) reach 4.5:1 with neither: move the fill away from the text.
        $fill = self::until($accent, $onAccent === self::LIGHT ? [0, 0, 0] : self::LIGHT, fn (array $c) => self::contrast($c, $onAccent) >= self::AA);
        $vars = [
            '--org-accent' => $accent,
            '--org-accent-fill' => $fill,
            '--org-on-accent' => $onAccent,
            '--org-accent-ink' => self::until($accent, [0, 0, 0], fn (array $c) => self::contrast($c, self::LIGHT) >= self::AA),
            '--org-accent-ink-dark' => self::until($accent, self::LIGHT, fn (array $c) => self::contrast($c, self::DARK) >= self::AA),
            '--org-accent-soft' => self::mix($accent, self::LIGHT, 0.86),
            '--org-accent-deep' => self::until(self::mix($accent, self::DARK, 0.45), [0, 0, 0], fn (array $c) => self::contrast($c, self::LIGHT) >= self::AA),
        ];

        return implode(' ', array_map(fn (string $name, array $rgb) => sprintf('%s: %s;', $name, self::hex($rgb)), array_keys($vars), $vars));
    }

    /** @return array{int, int, int}|null */
    private static function parse(?string $color): ?array
    {
        // Only "#rrggbb": anything else never reaches the style attribute.
        if ($color === null || preg_match('/^#([0-9a-f]{2})([0-9a-f]{2})([0-9a-f]{2})$/i', $color, $m) !== 1) {
            return null;
        }

        return [(int) hexdec($m[1]), (int) hexdec($m[2]), (int) hexdec($m[3])];
    }

    /**
     * Moves $color towards $target, step by step, until $ok accepts it.
     *
     * @param array{int, int, int}         $color
     * @param array{int, int, int}         $target
     * @param callable(array{int, int, int}): bool $ok
     *
     * @return array{int, int, int}
     */
    private static function until(array $color, array $target, callable $ok): array
    {
        for ($share = 0.0; $share < 1.0; $share += 0.05) {
            $candidate = self::mix($color, $target, $share);
            if ($ok($candidate)) {
                return $candidate;
            }
        }

        return $target;
    }

    /**
     * @param array{int, int, int} $a
     * @param array{int, int, int} $b
     *
     * @return array{int, int, int} $a with $share of $b
     */
    private static function mix(array $a, array $b, float $share): array
    {
        return [
            (int) round($a[0] + ($b[0] - $a[0]) * $share),
            (int) round($a[1] + ($b[1] - $a[1]) * $share),
            (int) round($a[2] + ($b[2] - $a[2]) * $share),
        ];
    }

    /**
     * @param array{int, int, int} $a
     * @param array{int, int, int} $b
     */
    private static function contrast(array $a, array $b): float
    {
        [$light, $dark] = [max(self::luminance($a), self::luminance($b)), min(self::luminance($a), self::luminance($b))];

        return ($light + 0.05) / ($dark + 0.05);
    }

    /** @param array{int, int, int} $rgb WCAG relative luminance */
    private static function luminance(array $rgb): float
    {
        $channel = static function (int $value): float {
            $c = $value / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        };

        return 0.2126 * $channel($rgb[0]) + 0.7152 * $channel($rgb[1]) + 0.0722 * $channel($rgb[2]);
    }

    /** @param array{int, int, int} $rgb */
    private static function hex(array $rgb): string
    {
        return sprintf('#%02x%02x%02x', ...$rgb);
    }
}
