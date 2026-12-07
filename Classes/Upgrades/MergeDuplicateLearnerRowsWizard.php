<?php

declare(strict_types=1);

namespace LMS3\Lms3scormplayer\Upgrades;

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

use LMS3\Lms3scormplayer\Tracking\LearnerRowMerge;
use TYPO3\CMS\Core\Attribute\UpgradeWizard;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Upgrades\UpgradeWizardInterface;

/**
 * The table of the learners' rows has a unique key for learner and package. The
 * database update cannot add it while one learner has several rows for one package: this wizard
 * makes one row of them. It needs no updated database, so it can run before the update.
 */
#[UpgradeWizard('lms3scormplayer_mergeDuplicateLearnerRows')]
final readonly class MergeDuplicateLearnerRowsWizard implements UpgradeWizardInterface
{
    private const TABLE = 'tx_lms3scormplayer_domain_model_userscormpackage';

    public function __construct(private ConnectionPool $connectionPool) {}

    public function getTitle(): string
    {
        return 'SCORM player: one row for a learner and a package';
    }

    public function getDescription(): string
    {
        return 'Two requests at the same moment could create two rows for one learner and one package. The'
            . ' rows are made one: the latest keeps its place in the module, completion, progress and time'
            . ' spent of all of them are kept. After this the database update can add the unique key'
            . ' "learner_package".';
    }

    public function updateNecessary(): bool
    {
        return $this->duplicates() !== [];
    }

    public function executeUpdate(): bool
    {
        $connection = $this->connectionPool->getConnectionForTable(self::TABLE);
        foreach ($this->duplicates() as $pair) {
            $rows = $connection->executeQuery(
                'SELECT * FROM ' . self::TABLE . ' WHERE user = :user AND package = :package',
                ['user' => (int)$pair['user'], 'package' => (int)$pair['package']],
                ['user' => Connection::PARAM_INT, 'package' => Connection::PARAM_INT]
            )->fetchAllAssociative();
            if (count($rows) < 2) {
                continue;
            }
            $plan = LearnerRowMerge::plan($rows);
            if ($plan['fields'] !== []) {
                $connection->update(self::TABLE, $plan['fields'], ['uid' => $plan['keep']]);
            }
            foreach ($plan['delete'] as $uid) {
                $connection->delete(self::TABLE, ['uid' => $uid], ['uid' => Connection::PARAM_INT]);
            }
        }

        return true;
    }

    public function getPrerequisites(): array
    {
        return [];
    }

    /**
     * @return list<array{user: int|string, package: int|string}>
     */
    private function duplicates(): array
    {
        return $this->connectionPool->getConnectionForTable(self::TABLE)->executeQuery(
            'SELECT user, package FROM ' . self::TABLE . ' GROUP BY user, package HAVING COUNT(*) > 1'
        )->fetchAllAssociative();
    }
}
