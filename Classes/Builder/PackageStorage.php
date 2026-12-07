<?php

declare(strict_types=1);

namespace LMS3\Lms3scormplayer\Builder;

use TYPO3\CMS\Core\Resource\ResourceStorage;
use TYPO3\CMS\Core\Resource\StorageRepository;

/**
 * The file storage the packages are kept in: the one of the folder "fileadmin" of the public folder. The
 * SCORM player reads the ZIP of a package from that folder and from no other, so a package in another
 * storage would be created and never be played. It need not be the default storage of TYPO3.
 *
 * @author (c) 2026 Stefan Ramaker <sramaker@learntube.de>
 */
final class PackageStorage
{
    /** the folder the SCORM player reads from */
    public const PUBLIC_FOLDER = 'fileadmin';

    public function __construct(private readonly StorageRepository $storageRepository)
    {
    }

    public function get(): ?ResourceStorage
    {
        foreach ($this->storageRepository->findByStorageType('Local') as $storage) {
            if (self::isOfThePublicFolder($storage->getConfiguration()) && $storage->isWritable()) {
                return $storage;
            }
        }

        return null;
    }

    /**
     * @param array<string, mixed> $configuration of a storage with the driver "Local"
     */
    public static function isOfThePublicFolder(array $configuration): bool
    {
        return ($configuration['pathType'] ?? '') === 'relative'
            && trim((string)($configuration['basePath'] ?? ''), '/') === self::PUBLIC_FOLDER;
    }
}
