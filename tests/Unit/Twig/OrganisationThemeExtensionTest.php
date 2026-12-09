<?php

namespace App\Tests\Unit\Twig;

use App\Entity\Organisation;
use App\Twig\OrganisationThemeExtension;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class OrganisationThemeExtensionTest extends TestCase
{
    public function testNoColorNoTheme(): void
    {
        self::assertSame('', $this->theme(null));
    }

    /** Anything but "#rrggbb" never reaches the style attribute. */
    #[DataProvider('invalidColors')]
    public function testOnlyHexColorsAreUsed(string $color): void
    {
        self::assertSame('', $this->theme($color));
    }

    /** @return iterable<array{string}> */
    public static function invalidColors(): iterable
    {
        yield ['red'];
        yield ['#fff'];
        yield ['#123456; background: url(x)'];
        yield ['"><script>'];
    }

    public function testTextOnTheColorIsWhiteOnDarkColorsAndDarkOnLightOnes(): void
    {
        self::assertSame('#ffffff', $this->vars('#1e3a8a')['--org-on-accent']);
        self::assertSame('#26312a', $this->vars('#f1c40f')['--org-on-accent']);
    }

    /** Whatever the color, the shades used for text keep a 4.5:1 contrast. */
    #[DataProvider('anyColors')]
    public function testTheShadesStayReadable(string $color): void
    {
        $vars = $this->vars($color);
        self::assertSame($color, $vars['--org-accent']);
        self::assertGreaterThanOrEqual(4.5, self::contrast($vars['--org-accent-fill'], $vars['--org-on-accent']), 'text on the color');
        self::assertGreaterThanOrEqual(4.5, self::contrast($vars['--org-accent-ink'], '#ffffff'), 'the color as text');
        self::assertGreaterThanOrEqual(4.5, self::contrast($vars['--org-accent-ink-dark'], '#161c18'), 'the color as text, dark theme');
        self::assertGreaterThanOrEqual(4.5, self::contrast($vars['--org-accent-deep'], '#ffffff'), 'white text on the banner');
    }

    /** @return iterable<array{string}> */
    public static function anyColors(): iterable
    {
        foreach (['#000000', '#ffffff', '#f1c40f', '#c0392b', '#1e3a8a', '#4f6f55', '#00ffff', '#ff00ff', '#7f7f7f'] as $color) {
            yield $color => [$color];
        }
    }

    private function theme(?string $color): string
    {
        return (new OrganisationThemeExtension())->theme((new Organisation())->setColor($color));
    }

    /** @return array<string, string> */
    private function vars(string $color): array
    {
        preg_match_all('/(--[a-z-]+): (#[0-9a-f]{6});/', $this->theme($color), $matches, PREG_SET_ORDER);

        return array_column($matches, 2, 1);
    }

    private static function contrast(string $a, string $b): float
    {
        $luminance = static function (string $hex): float {
            $channels = array_map(static function (string $pair): float {
                $c = hexdec($pair) / 255;

                return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
            }, str_split(substr($hex, 1), 2));

            return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
        };
        [$x, $y] = [$luminance($a), $luminance($b)];

        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }
}
