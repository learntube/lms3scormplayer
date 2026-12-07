<?php

declare(strict_types=1);

namespace LMS3\Lms3scormplayer\Service;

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

use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\SingletonInterface;

/**
 * @author (c) 2026 Stefan Ramaker <sramaker@learntube.de>
 */
class ScormProgressService implements SingletonInterface
{
    public function __construct(private readonly ConnectionPool $connectionPool)
    {
    }

    public function getScormProgress(int $packageId, int $userId): float|int
    {
        if ($packageId <= 0 || $userId <= 0) {
            return 0;
        }

        $connection = $this->connectionPool
            ->getConnectionForTable('tx_lms3scormplayer_domain_model_userscormpackage');

        $sql = 'SELECT completed, progress FROM tx_lms3scormplayer_domain_model_userscormpackage '
            . 'WHERE user = :user AND package = :package LIMIT 1';

        $row = $connection->executeQuery(
            $sql,
            [
                'user' => $userId,
                'package' => $packageId,
            ],
            [
                'user' => Connection::PARAM_INT,
                'package' => Connection::PARAM_INT,
            ]
        )->fetchAssociative();

        if (!$row) {
            return 0;
        }

        $completed = (int)$row['completed'];
        $progress = (float)$row['progress'];

        if ($completed === 1) {
            return 100;
        }

        // If progress is a whole number (e.g., 50.00), return it as an integer (e.g., 50)
        if ($progress === (float)(int)$progress) {
            return (int)$progress;
        }

        return $progress;
    }
}
