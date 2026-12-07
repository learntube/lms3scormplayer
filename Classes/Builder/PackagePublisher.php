<?php

declare(strict_types=1);

namespace LMS3\Lms3scormplayer\Builder;

use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Resource\Enum\DuplicationBehavior;
use TYPO3\CMS\Core\Resource\Exception as ResourceException;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Core\Resource\FileRepository;
use TYPO3\CMS\Core\Resource\Folder;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Makes a built ZIP the package of a SCORM package record: it goes into a folder of the add-on in the storage
 * the player reads from (PackageStorage), becomes the record's zip_file instead of the ZIP it had, and the
 * files of earlier versions go. A package file is the add-on's own; the editor needs the right to edit the
 * record (which TYPO3 has checked), not a file mount for that folder.
 *
 * @author (c) 2026 Stefan Ramaker <sramaker@learntube.de>
 */
class PackagePublisher
{
    public const TABLE = 'tx_lms3scormplayer_domain_model_scormpackage';
    public const FIELD = 'zip_file';
    // where the player unpacks packages, below the public folder (its default; see ScormPlayerService)
    private const UNPACKED = 'scorm';

    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly FileRepository $fileRepository,
        private readonly PackageStorage $packageStorage,
        private readonly UnpackedVersions $unpackedVersions,
        private readonly ResourceFactory $resourceFactory,
    ) {
    }

    public function hasPackage(int $uid): bool
    {
        return $this->fileRepository->findByRelation(self::TABLE, self::FIELD, $uid) !== [];
    }

    /**
     * @param string $zipPath the built ZIP; its name is the name of the package file (PackageName::zip())
     * @param string $folder the add-on's folder in the storage, e.g. "pdfslides"
     * @return File the package file
     * @throws BuildException
     */
    public function publish(int $uid, string $zipPath, string $folder): File
    {
        $zipName = basename($zipPath);
        $zip = $this->store($zipPath, $zipName, $folder);
        $previous = $this->fileRepository->findByRelation(self::TABLE, self::FIELD, $uid);
        $replaced = array_values(array_map(
            static fn(FileReference $reference): string => $reference->getOriginalFile()->getName(),
            $previous
        ));
        $this->attach($uid, $zip, $previous);
        foreach ($previous as $reference) {
            $this->removeGeneratedFile($reference->getOriginalFile(), $folder, $zip);
        }
        // The player unpacks a package to <scorm>/<uid>_<zip name>/. The version that was played until now
        // stays for a day, for the learners who are in it; older ones go.
        $this->unpackedVersions->tidy(Environment::getPublicPath() . '/' . self::UNPACKED, $uid, $zipName, $replaced, time());

        return $zip;
    }

    /**
     * A package record was deleted: the package files made for it go from the public folder, unless another
     * record uses them. Restored from the recycler, the record has no package and has to be built again.
     */
    public function removePackagesOfDeletedRecord(int $uid, string $folder): void
    {
        // the references of the deleted record, deleted with it
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_file_reference');
        $queryBuilder->getRestrictions()->removeAll();
        $files = $queryBuilder->select('uid_local')->from('sys_file_reference')->where(
            $queryBuilder->expr()->eq('tablenames', $queryBuilder->createNamedParameter(self::TABLE)),
            $queryBuilder->expr()->eq('fieldname', $queryBuilder->createNamedParameter(self::FIELD)),
            $queryBuilder->expr()->eq('uid_foreign', $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT))
        )->executeQuery()->fetchFirstColumn();
        foreach (array_unique(array_map('intval', $files)) as $fileUid) {
            try {
                $file = $this->resourceFactory->getFileObject($fileUid);
            } catch (\Throwable) {
                continue;
            }
            $this->removeGeneratedFile($file, $folder, null, $uid);
        }
    }

    /**
     * A package record, hidden or not: an editor works on a hidden package as on any other. Only a record in
     * the recycler is left out, unless asked for.
     *
     * @return array<string, mixed>|null
     */
    public static function record(ConnectionPool $connectionPool, int $uid, bool $deletedToo = false): ?array
    {
        $queryBuilder = $connectionPool->getQueryBuilderForTable(self::TABLE);
        $queryBuilder->getRestrictions()->removeAll();
        $queryBuilder->select('*')->from(self::TABLE)->where(
            $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT))
        );
        $deleteField = (string)($GLOBALS['TCA'][self::TABLE]['ctrl']['delete'] ?? '');
        if ($deleteField !== '' && !$deletedToo) {
            $queryBuilder->andWhere($queryBuilder->expr()->eq($deleteField, 0));
        }
        $record = $queryBuilder->executeQuery()->fetchAssociative();

        return $record === false ? null : $record;
    }

    /**
     * @throws BuildException
     */
    private function store(string $path, string $name, string $folderName): File
    {
        $storage = $this->packageStorage->get();
        if ($storage === null) {
            throw new BuildException(BuildException::STORAGE);
        }
        $evaluatePermissions = $storage->getEvaluatePermissions();
        $storage->setEvaluatePermissions(false);
        try {
            $folder = $storage->hasFolder($folderName) ? $storage->getFolder($folderName) : $storage->createFolder($folderName);
            /** @var Folder $folder */
            return $storage->addFile($path, $folder, $name, DuplicationBehavior::REPLACE);
        } catch (ResourceException | \RuntimeException | \InvalidArgumentException $exception) {
            throw new BuildException(BuildException::STORAGE_WRITE, [$exception->getMessage()], $exception);
        } finally {
            $storage->setEvaluatePermissions($evaluatePermissions);
        }
    }

    /**
     * The ZIP becomes the package's file (one file reference, replacing the previous one)
     *
     * @param FileReference[] $previous references of the earlier version, removed here: the DataHandler only
     *                                  removes them when the backend form sends their deletion itself
     * @throws BuildException
     */
    private function attach(int $uid, File $zip, array $previous): void
    {
        $record = self::record($this->connectionPool, $uid) ?? [];
        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->bypassAccessCheckForRecords = true;
        $dataHandler->start([
            'sys_file_reference' => [
                'NEW1' => [
                    'uid_local' => $zip->getUid(),
                    'tablenames' => self::TABLE,
                    'uid_foreign' => $uid,
                    'fieldname' => self::FIELD,
                    'pid' => (int)($record['pid'] ?? 0),
                ],
            ],
            self::TABLE => [$uid => [self::FIELD => 'NEW1']],
        ], [
            'sys_file_reference' => array_fill_keys(
                array_map(static fn(FileReference $reference): int => (int)$reference->getUid(), $previous),
                ['delete' => 1]
            ),
        ]);
        $dataHandler->process_datamap();
        $dataHandler->process_cmdmap();
        if ($dataHandler->errorLog !== []) {
            throw new BuildException(BuildException::ATTACH, [implode(' ', $dataHandler->errorLog)]);
        }
    }

    /**
     * A package file that was made here (in the add-on's folder) and that nothing uses any more goes
     *
     * @param int $deletedRecord a record that is deleted: its references do not count as a use
     */
    private function removeGeneratedFile(File $file, string $folder, ?File $current, int $deletedRecord = 0): void
    {
        if ($file->getUid() === $current?->getUid() || !str_starts_with(trim($file->getIdentifier(), '/'), trim($folder, '/') . '/')) {
            return;
        }
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('sys_file_reference');
        $queryBuilder->getRestrictions()->removeAll();
        $queryBuilder->count('uid')->from('sys_file_reference')->where(
            $queryBuilder->expr()->eq('uid_local', $queryBuilder->createNamedParameter($file->getUid(), Connection::PARAM_INT)),
            $queryBuilder->expr()->eq('deleted', 0)
        );
        if ($deletedRecord > 0) {
            $queryBuilder->andWhere($queryBuilder->expr()->or(
                $queryBuilder->expr()->neq('tablenames', $queryBuilder->createNamedParameter(self::TABLE)),
                $queryBuilder->expr()->neq('uid_foreign', $queryBuilder->createNamedParameter($deletedRecord, Connection::PARAM_INT))
            ));
        }
        if ((int)$queryBuilder->executeQuery()->fetchOne() !== 0) {
            return;
        }
        $storage = $file->getStorage();
        $evaluatePermissions = $storage->getEvaluatePermissions();
        $storage->setEvaluatePermissions(false);
        try {
            $file->delete();
        } catch (\Throwable) {
            // the new package is in place: a file of an earlier version that stays is no reason to fail
        } finally {
            $storage->setEvaluatePermissions($evaluatePermissions);
        }
    }
}
