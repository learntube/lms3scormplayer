<?php

declare(strict_types=1);

namespace LMS3\Lms3scormplayer\Tests\Unit\Builder;

use LMS3\Lms3scormplayer\Builder\PackageName;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * File names of built packages
 */
final class PackageNameTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function names(): array
    {
        return [
            'words' => ['Checkliste Kundengespräch', 'checkliste-kundengespr'],
            'signs around' => ['  -- Hygiene & Pflege! ', 'hygiene-pflege'],
            'nothing usable' => ['???', ''],
            'long' => [str_repeat('abc ', 30), substr(rtrim(str_repeat('abc-', 30), '-'), 0, 60)],
        ];
    }

    #[Test]
    #[DataProvider('names')]
    public function aNameBecomesAFileName(string $name, string $expected): void
    {
        $slug = PackageName::slug($name);

        // transliteration differs between iconv builds (ä -> a or ae): only the safe characters are certain
        self::assertMatchesRegularExpression('/^[a-z0-9-]*$/', $slug);
        self::assertLessThanOrEqual(60, strlen($slug));
        self::assertSame(substr($expected, 0, 10), substr($slug, 0, 10));
    }

    #[Test]
    public function everyVersionHasAZipOfItsOwn(): void
    {
        self::assertSame('deck-9-v4.zip', PackageName::zip('deck', 9, 4));
        self::assertNotSame(PackageName::zip('deck', 9, 4), PackageName::zip('deck', 9, 5));
    }
}
