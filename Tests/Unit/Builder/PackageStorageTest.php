<?php

declare(strict_types=1);

namespace LMS3\Lms3scormplayer\Tests\Unit\Builder;

use LMS3\Lms3scormplayer\Builder\PackageStorage;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Which file storage is the one of the folder the SCORM player reads packages from.
 */
final class PackageStorageTest extends TestCase
{
    /**
     * @return array<string, array{array<string, mixed>, bool}>
     */
    public static function configurations(): array
    {
        return [
            'fileadmin as TYPO3 creates it' => [['basePath' => 'fileadmin/', 'pathType' => 'relative'], true],
            'without the slash' => [['basePath' => 'fileadmin', 'pathType' => 'relative'], true],
            'with slashes around' => [['basePath' => '/fileadmin/', 'pathType' => 'relative'], true],
            'a folder inside fileadmin' => [['basePath' => 'fileadmin/customer/', 'pathType' => 'relative'], false],
            'another folder of the public folder' => [['basePath' => 'uploads/', 'pathType' => 'relative'], false],
            'an absolute path of that name' => [['basePath' => '/fileadmin/', 'pathType' => 'absolute'], false],
            'outside of the public folder' => [['basePath' => '/var/data/', 'pathType' => 'absolute'], false],
            'no configuration' => [[], false],
        ];
    }

    /**
     * @param array<string, mixed> $configuration
     */
    #[Test]
    #[DataProvider('configurations')]
    public function onlyTheStorageOfThePublicFolderFileadminIsTaken(array $configuration, bool $expected): void
    {
        self::assertSame($expected, PackageStorage::isOfThePublicFolder($configuration));
    }
}
