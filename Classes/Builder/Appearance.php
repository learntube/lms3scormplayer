<?php

declare(strict_types=1);

namespace LMS3\Lms3scormplayer\Builder;

use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * The look an installation gives the packages it builds: an accent colour and a style sheet of its own, which
 * a package gets on top of the one of its add-on. Which settings an add-on reads is its own matter; this
 * checks what they hold.
 *
 * @author (c) 2026 Stefan Ramaker <sramaker@learntube.de>
 */
class Appearance
{
    /** a style sheet for packages is a few rules; more than this is a wrong file */
    public const MAX_CSS_BYTES = 262144;

    /** on a light accent colour */
    public const DARK = '#111827';

    /**
     * @param iterable<mixed> $candidates in the order they count, e.g. the field of the record, then a setting
     * @return string the first valid colour, '' when none is
     */
    public static function firstColor(iterable $candidates): string
    {
        foreach ($candidates as $candidate) {
            $color = self::color($candidate);
            if ($color !== '') {
                return $color;
            }
        }

        return '';
    }

    /**
     * A colour as it may be written into a style sheet: "#" and six hexadecimal digits, nothing else
     */
    public static function color(mixed $value): string
    {
        $value = is_string($value) ? trim($value) : '';

        return preg_match('/^#[0-9a-fA-F]{6}$/', $value) === 1 ? $value : '';
    }

    /**
     * The colour of what stands on the accent colour (a tick, a button text): white, or a dark colour when
     * white would not be seen on it
     *
     * @return string '' for white
     */
    public static function contrastColor(string $accentColor): string
    {
        if (self::color($accentColor) === '') {
            return '';
        }
        $channels = array_map(
            static function (string $hex): float {
                $value = hexdec($hex) / 255;

                return $value <= 0.03928 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
            },
            str_split(substr($accentColor, 1), 2)
        );
        $luminance = 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];

        // contrast of white on the colour, as WCAG counts it: below 3 a tick is hard to see
        return 1.05 / ($luminance + 0.05) < 3.0 ? self::DARK : '';
    }

    /**
     * @param string $path EXT:… or a path below the public folder, e.g. fileadmin/slides.css
     * @return string the rules of the style sheet, '' when none is set or the file cannot be used
     */
    public function styleSheet(string $path): string
    {
        $path = trim($path);
        if ($path === '' || !str_ends_with(strtolower($path), '.css')) {
            return '';
        }
        $file = $this->absolutePath($path);
        if ($file === '' || !is_file($file) || filesize($file) > self::MAX_CSS_BYTES) {
            return '';
        }

        return trim((string)file_get_contents($file));
    }

    protected function absolutePath(string $path): string
    {
        return GeneralUtility::getFileAbsFileName($path);
    }
}
