<?php

declare(strict_types=1);

namespace LMS3\Lms3scormplayer\Command;

/* * *************************************************************
 *
 *  Copyright notice
 *
 *  All rights reserved
 *
 *  This script is part of the TYPO3 project. The TYPO3 project is
 *  free software; you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License as published by
 *  the Free Software Foundation; either version 2 of the License, or
 *  (at your option) any later version.
 *
 *  The GNU General Public License can be found at
 *  http://www.gnu.org/copyleft/gpl.html.
 *
 *  This script is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *
 *  This copyright notice MUST APPEAR in all copies of the script!
 * ************************************************************* */

use LMS3\Lms3scormplayer\Service\ScormPlayerService;
use LMS3\Lms3scormplayer\Service\UnusedPackageFolders;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Helper\Helper;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Removes the folders of unpacked packages that nobody uses any more. The player unpacks a
 * package into <uid>_<name of its ZIP>/ when it is first shown, and that folder stays when
 * the record is deleted or gets a ZIP of another name.
 *
 * Which folders may go is decided by UnusedPackageFolders. This command tells it the package
 * records and the folders of their ZIPs, and removes what it names.
 */
#[AsCommand(
    name: 'lms3scormplayer:cleanup',
    description: 'Removes folders of unpacked SCORM packages that no package record uses any more.'
)]
class CleanupCommand extends Command
{
    private const TABLE = 'tx_lms3scormplayer_domain_model_scormpackage';

    /**
     * @param string|null $publicPath the folder --path is relative to, null: the public folder of the installation
     */
    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly ScormPlayerService $scormPlayerService,
        private readonly UnusedPackageFolders $unusedPackageFolders,
        private readonly ?string $publicPath = null,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->setHelp(implode("\n", [
                'Looks at the folders directly inside the folder the SCORM packages are unpacked into and removes',
                ' - folders of package records that do not exist any more,',
                ' - folders of an earlier ZIP of a package, once the ZIP it has now is unpacked,',
                ' - folders an unpacking that broke off left behind.',
                'Nothing is removed before the grace period is over. Files, symbolic links and folders that are',
                'not named like the folder of a package (uid_name) are left alone.',
                '',
                'Every folder in --path whose name starts with a number and an underscore is taken as the folder',
                'of a package: give the folder of the TypoScript setting "extractedScormPackagesPath" and no',
                'other, and look at the result of --dry-run first.',
            ]))
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only report what would be removed')
            ->addOption(
                'path',
                null,
                InputOption::VALUE_REQUIRED,
                'Folder the packages are unpacked into, relative to the public folder'
                . ' (TypoScript setting "extractedScormPackagesPath")',
                'scorm'
            )
            ->addOption(
                'grace-hours',
                null,
                InputOption::VALUE_REQUIRED,
                'Grace period in hours: a folder unpacked within it is kept, and so is the folder of the ZIP'
                . ' it replaced',
                '24'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $dryRun = (bool)$input->getOption('dry-run');
        $graceHours = (string)$input->getOption('grace-hours');
        if (preg_match('/^\d{1,6}$/', $graceHours) !== 1) {
            $output->writeln('<error>--grace-hours takes a whole number of hours, 0 or more.</error>');
            return Command::FAILURE;
        }
        $path = (string)$input->getOption('path');
        $directory = $this->resolveDirectory($path);
        if ($directory === null) {
            $output->writeln(sprintf(
                '<error>"%s" is not a folder inside the public folder.</error>',
                OutputFormatter::escape($path)
            ));
            return Command::FAILURE;
        }

        $unused = $this->unusedPackageFolders->find(
            $directory,
            $this->currentFolders(),
            (int)$graceHours * 3600,
            time()
        );
        $count = 0;
        $bytes = 0;
        $failed = 0;
        foreach ($unused as $folder) {
            $size = $this->size($directory . '/' . $folder['name']);
            if (!$dryRun && !GeneralUtility::rmdir($directory . '/' . $folder['name'], true)) {
                $output->writeln(sprintf(
                    '<error>Could not remove %s completely.</error>',
                    OutputFormatter::escape($folder['name'])
                ));
                $failed++;
                continue;
            }
            // names of folders are not markup of the console
            $output->writeln(OutputFormatter::escape(sprintf(
                '%s %s (%s): %s',
                $dryRun ? 'Would remove' : 'Removed',
                $folder['name'],
                Helper::formatMemory($size),
                $folder['reason']
            )));
            $count++;
            $bytes += $size;
        }

        $output->writeln(sprintf(
            $dryRun ? '%d %s can be removed, %s. Nothing was removed (--dry-run).' : '%d %s removed, %s freed.',
            $count,
            $count === 1 ? 'folder' : 'folders',
            Helper::formatMemory($bytes)
        ));

        return $failed === 0 ? Command::SUCCESS : Command::FAILURE;
    }

    /**
     * The folder to clean up: the one a path below the public folder names, without "." or ".." in
     * it. A deployment that keeps data outside of its releases makes this folder a symbolic link
     * to a shared place: that link is followed. Never the public folder itself or a folder that
     * holds it, whatever a link points to.
     */
    private function resolveDirectory(string $path): ?string
    {
        $publicPath = realpath($this->publicPath ?? Environment::getPublicPath());
        $relative = trim(str_replace('\\', '/', $path), '/');
        if ($publicPath === false || $relative === '' || preg_match('#(^|/)\.\.?(/|$)#', $relative) === 1) {
            return null;
        }
        $directory = realpath($publicPath . '/' . $relative);
        if (
            $directory === false
            || !is_dir($directory)
            || str_starts_with($publicPath . '/', rtrim($directory, '/') . '/')
        ) {
            return null;
        }

        return $directory;
    }

    /**
     * The package records that exist, of every language, each with the folder of its ZIP: the
     * records and files ScormPackageService::queryPackageWithFile() reads, the folder names
     * ScormPlayerService::getExtractPath() gives. A translation is a record of its own with its
     * own ZIP, and the folder of that ZIP starts with the uid of the translation.
     *
     * @return array<int, list<string>> uid => folder names, none for a record without a ZIP
     */
    private function currentFolders(): array
    {
        $connection = $this->connectionPool->getConnectionForTable(self::TABLE);
        $table = self::TABLE;
        // the table has no "deleted" column as long as its TCA names none
        $deleteField = (string)($GLOBALS['TCA'][self::TABLE]['ctrl']['delete'] ?? '');
        $where = $deleteField !== '' ? 'WHERE sp.' . $connection->quoteIdentifier($deleteField) . ' = 0' : '';
        $sql = <<<SQL
            SELECT
                sp.uid,
                f.identifier
            FROM
                $table sp
            LEFT JOIN
                sys_file_reference r
                ON
                    r.tablenames = '$table' AND
                    r.fieldname = 'zip_file' AND
                    r.uid_foreign = sp.uid AND
                    r.deleted = 0 AND
                    r.hidden = 0
            LEFT JOIN
                sys_file f
                ON f.uid = r.uid_local
            $where
        SQL;

        $folders = [];
        foreach ($connection->executeQuery($sql)->fetchAllAssociative() as $row) {
            $uid = (int)$row['uid'];
            $folders[$uid] ??= [];
            if ((string)($row['identifier'] ?? '') !== '') {
                $folders[$uid][] = $this->scormPlayerService->getExtractFolderName($uid, (string)$row['identifier']);
            }
        }

        return $folders;
    }

    /**
     * Bytes of the files in a folder. Symbolic links are not followed: what is behind them is
     * not removed either.
     */
    private function size(string $folder): int
    {
        $size = 0;
        try {
            $files = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($folder, \FilesystemIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::LEAVES_ONLY,
                \RecursiveIteratorIterator::CATCH_GET_CHILD
            );
            foreach ($files as $file) {
                if ($file->isFile() && !$file->isLink()) {
                    $size += $file->getSize();
                }
            }
        } catch (\RuntimeException) {
            // a folder that cannot be read: what was counted so far
        }

        return $size;
    }
}
