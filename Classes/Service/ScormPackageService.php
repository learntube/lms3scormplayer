<?php

/**
 * @noinspection PhpUnhandledExceptionInspection
 * @noinspection PhpComposerExtensionStubsInspection
 * @noinspection PhpClassConstantAccessedViaChildClassInspection
 */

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

use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * @author (c) 2026 Stefan Ramaker <sramaker@learntube.de>
 */
class ScormPackageService
{
    private int $user;
    protected Context $context;
    private Connection $connection;

    public function __construct(Connection $connection)
    {
        $this->context = GeneralUtility::makeInstance(Context::class);
        $this->connection = $connection;
        $this->user = $this->context->getPropertyFromAspect('frontend.user', 'id', 0);
    }

    /**
     * The package for the language of the visitor. "uid" is always the default language record, which everything
     * about the learner is stored for; "name" and "identifier" (the file) come from the translation of the current
     * language where there is one, and "extract_uid" names the record whose file is played.
     */
    public function queryPackageById(int $uid): array
    {
        $default = $this->queryPackageWithFile('sp.uid = :uid', ['uid' => $this->resolveDefaultUid($uid)]);
        if ($default === []) {
            return [];
        }
        $default['extract_uid'] = (int)$default['uid'];

        $language = (int)$this->context->getPropertyFromAspect('language', 'contentId', 0);
        $translation = $language > 0
            ? $this->queryPackageWithFile(
                // "Copy" in the translation wizard only sets l10n_source, "Translate" sets l10n_parent as well
                '(sp.l10n_parent = :parent OR sp.l10n_source = :parent) AND sp.sys_language_uid = :language',
                ['parent' => (int)$default['uid'], 'language' => $language]
            )
            : [];
        if (empty($translation['identifier'])) {
            return $default;
        }

        return [
            'uid' => $default['uid'],
            'name' => $translation['name'],
            'identifier' => $translation['identifier'],
            'extract_uid' => (int)$translation['uid'],
        ];
    }

    /**
     * The record of the default language for a package record of any language
     */
    public function defaultUid(int $uid): int
    {
        return $this->resolveDefaultUid($uid);
    }

    private function resolveDefaultUid(int $uid): int
    {
        $row = $this->connection->executeQuery(
            'SELECT sys_language_uid, l10n_parent, l10n_source FROM tx_lms3scormplayer_domain_model_scormpackage WHERE uid = :uid',
            ['uid' => $uid],
            ['uid' => Connection::PARAM_INT]
        )->fetchAssociative();
        if ($row === false || (int)$row['sys_language_uid'] <= 0) {
            return $uid;
        }

        return (int)$row['l10n_parent'] ?: (int)$row['l10n_source'] ?: $uid;
    }

    /**
     * @param array<string, int> $parameters
     */
    private function queryPackageWithFile(string $where, array $parameters): array
    {
        $sql = <<<SQL
            SELECT
                sp.uid,
                sp.name,
                f.identifier
            FROM
                tx_lms3scormplayer_domain_model_scormpackage sp
            LEFT JOIN
                sys_file_reference r
                ON
                    r.tablenames = 'tx_lms3scormplayer_domain_model_scormpackage' AND
                    r.fieldname = 'zip_file' AND
                    r.uid_foreign = sp.uid AND
                    r.deleted = 0 AND
                    r.hidden = 0
            LEFT JOIN
                sys_file f
                ON f.uid = r.uid_local
            WHERE
                ($where) AND sp.deleted = 0 AND sp.hidden = 0
            LIMIT 1
        SQL;

        return $this->connection
            ->executeQuery($sql, $parameters, array_fill_keys(array_keys($parameters), Connection::PARAM_INT))
            ->fetchAssociative() ?: [];
    }

    public function hasTranslations(int $package): bool
    {
        return (int)$this->connection->executeQuery(
            'SELECT COUNT(*) FROM tx_lms3scormplayer_domain_model_scormpackage'
            . ' WHERE sys_language_uid > 0 AND deleted = 0 AND (l10n_parent = :package OR l10n_source = :package)',
            ['package' => $package],
            ['package' => Connection::PARAM_INT]
        )->fetchOne() > 0;
    }

    /**
     * What the current user reached in a translation counts for the default language record, which everything
     * that asks for completion or progress reads: completed stays completed, the progress only grows.
     */
    public function shareProgress(int $defaultPackage, bool $completed, float $progress): void
    {
        $record = $this->queryUserPackage($defaultPackage);
        if ($record === []) {
            $this->createUserPackage($defaultPackage, serialize([]), '', $completed, $completed ? 100.0 : $progress);
            return;
        }

        if ($completed && (int)$record['completed'] !== 1) {
            $this->setProperty((int)$record['uid'], 'completed', true);
            $this->markCompleted((int)$record['uid']);
        }
        $reached = max($completed ? 100.0 : $progress, (float)$record['progress']);
        if ($reached > (float)$record['progress']) {
            $this->setProperty((int)$record['uid'], 'progress', $reached);
        }
    }

    public function queryUserPackage(int $package): array
    {
        $sql = <<<SQL
            SELECT
                usp.*
            FROM
                tx_lms3scormplayer_domain_model_userscormpackage usp
            WHERE
                usp.user = $this->user AND
                usp.package = :package
            LIMIT 1
        SQL;

        $result = $this->connection
            ->executeQuery(
                $sql,
                [
                    'package' => $package
                ],
                [
                    'package' => Connection::PARAM_INT
                ]
            )
            ->fetchAllAssociative();

        if (!empty($result)) {
            return $result[0];
        } else {
            return [];
        }
    }

    public function queryUserPackageCount(int $package): int
    {
        return $this->connection->count(
            'uid',
            'tx_lms3scormplayer_domain_model_userscormpackage',
            ['package' => $package, 'user' => $this->user]
        );
    }

    public function createUserPackage(
        int $package,
        string $lessonLocations,
        string $suspendData,
        bool $completed = false,
        float $progress = 0.0,
        string $progressDecoder = ''
    ): void {
        $dql = <<<DQL
            INSERT IGNORE INTO
                tx_lms3scormplayer_domain_model_userscormpackage(
                    user,
                    package,
                    lesson_locations,
                    suspend_data,
                    tstamp,
                    completed,
                    completed_at,
                    progress,
                    progress_decoder
                )
            VALUES
                (:user, :package, :lessonLocations, :suspendData, :tstamp, :completed, :completedAt, :progress, :progressDecoder)
        DQL;

        try {
            $this->connection->executeStatement(
                $dql,
                [
                    'user' => $this->user,
                    'package' => $package,
                    'lessonLocations' => $lessonLocations,
                    'suspendData' => $suspendData,
                    'tstamp' => $this->context->getPropertyFromAspect('date', 'timestamp'),
                    'completed' => $completed,
                    'completedAt' => $completed ? $this->context->getPropertyFromAspect('date', 'timestamp') : 0,
                    'progress' => $progress,
                    'progressDecoder' => $progressDecoder
                ],
                [
                    'user' => Connection::PARAM_INT,
                    'package' => Connection::PARAM_INT,
                    'lessonLocations' => Connection::PARAM_STR,
                    'suspendData' => Connection::PARAM_STR,
                    'tstamp' => Connection::PARAM_INT,
                    'completed' => Connection::PARAM_BOOL,
                    'completedAt' => Connection::PARAM_INT,
                    'progress' => Connection::PARAM_STR,
                    'progressDecoder' => Connection::PARAM_STR
                ]
            );
        } catch (\Exception $e) {
        }
    }

    /**
     * Time of the first completion: later commits of a completed package keep it
     */
    public function markCompleted(int $uid): void
    {
        try {
            $this->connection->executeStatement(
                'UPDATE tx_lms3scormplayer_domain_model_userscormpackage SET completed_at = :now WHERE uid = :uid AND completed_at = 0',
                ['now' => $this->context->getPropertyFromAspect('date', 'timestamp'), 'uid' => $uid],
                ['now' => Connection::PARAM_INT, 'uid' => Connection::PARAM_INT]
            );
        } catch (\Exception $e) {
        }
    }

    /**
     * Writes several columns of a learner's row with one statement
     *
     * @param array<string, bool|int|float|string|null> $fields column => value
     * @param array{visit: string, save: int}|null $unlessNewerSave the row is left as it is when a newer
     *                                                              save of this visit was stored meanwhile
     * @return bool the row was written
     * @throws \Doctrine\DBAL\Exception e.g. when the database lacks a column of a newer version
     */
    public function updateUserPackage(int $uid, array $fields, ?array $unlessNewerSave = null): bool
    {
        if ($fields === []) {
            return true;
        }
        $queryBuilder = $this->connection->createQueryBuilder();
        $queryBuilder
            ->update('tx_lms3scormplayer_domain_model_userscormpackage')
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT)));
        foreach ($fields as $column => $value) {
            $type = match (true) {
                is_bool($value) => Connection::PARAM_BOOL,
                is_int($value) => Connection::PARAM_INT,
                $value === null => Connection::PARAM_NULL,
                default => Connection::PARAM_STR,
            };
            $queryBuilder->set($column, $queryBuilder->createNamedParameter($value, $type), false);
        }
        if ($unlessNewerSave !== null) {
            $queryBuilder->andWhere(
                'NOT (' . $queryBuilder->expr()->and(
                    $queryBuilder->expr()->eq('visit_id', $queryBuilder->createNamedParameter($unlessNewerSave['visit'])),
                    $queryBuilder->expr()->gte(
                        'visit_save',
                        $queryBuilder->createNamedParameter($unlessNewerSave['save'], Connection::PARAM_INT)
                    )
                ) . ')'
            );
        }

        return $queryBuilder->executeStatement() > 0;
    }

    public function setProperty(int $uid, string $property, mixed $value): void
    {
        $dql = <<<DQL
            UPDATE
                tx_lms3scormplayer_domain_model_userscormpackage
            SET
                $property = :value
            WHERE
                uid = :uid
        DQL;

        $type = Connection::PARAM_STR;
        if (is_bool($value)) {
            $type = Connection::PARAM_BOOL;
        } elseif (is_int($value)) {
            $type = Connection::PARAM_INT;
        }

        try {
            $this->connection
                ->executeStatement(
                    $dql,
                    [
                        'uid' => $uid,
                        'value' => $value
                    ],
                    [
                        'uid' => Connection::PARAM_INT,
                        'value' => $type
                    ]
                );
        } catch (\Exception $e) {
        }
    }

    public function queryCurrentUser(): array
    {
        if (empty($this->user)) {
            return [];
        }

        $sql = <<<SQL
            SELECT
                u.uid,
                u.first_name,
                u.last_name
            FROM
                fe_users u
            WHERE
                u.uid = $this->user AND
                u.disable = 0 AND
                u.deleted = 0
            LIMIT 1
        SQL;

        $result = $this->connection->executeQuery($sql)->fetchAllAssociative();

        // no row: the account was disabled or deleted while its session is still open
        return $result[0] ?? [];
    }
}
