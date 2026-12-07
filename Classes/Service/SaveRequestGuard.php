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

use TYPO3\CMS\Core\Crypto\HashService;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\FrontendRestrictionContainer;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Which save requests the player accepts: only for a package and a mode
 * (logged-in learner or guest) it has shown on that page itself.
 *
 * The address the player hands to the browser carries a token for the page,
 * the package and the mode. A request without a valid token (a page that was
 * opened before the token existed) is accepted when a player element with
 * that package and mode is on the page. Without either, anyone could save
 * state for any package through any page.
 */
class SaveRequestGuard
{
    public const TOKEN_PARAMETER = 'saveToken';

    private const SECRET = 'lms3scormplayer/save';
    private const CONTENT_TYPE = 'lms3scormplayer_scormplayeriframe';

    public function __construct(
        private readonly HashService $hashService,
        private readonly ConnectionPool $connectionPool,
        private readonly ScormPackageService $scormPackageService,
    ) {}

    public function token(int $pageId, int $packageUid, string $runtimeMode): string
    {
        return $this->hashService->hmac($pageId . '|' . $packageUid . '|' . $runtimeMode, self::SECRET);
    }

    public function isAllowed(int $pageId, int $packageUid, string $runtimeMode, string $token): bool
    {
        if ($pageId <= 0 || $packageUid <= 0 || !in_array($runtimeMode, ['fe', 'nonfe'], true)) {
            return false;
        }
        if ($token !== '' && hash_equals($this->token($pageId, $packageUid, $runtimeMode), $token)) {
            return true;
        }

        return $this->isPlayedOnPage($pageId, $packageUid, $runtimeMode);
    }

    /**
     * A player element the visitor may see on this page plays the package in this mode
     */
    private function isPlayedOnPage(int $pageId, int $packageUid, string $runtimeMode): bool
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable('tt_content');
        $queryBuilder->setRestrictions(GeneralUtility::makeInstance(FrontendRestrictionContainer::class));
        $elements = $queryBuilder
            ->select('pi_flexform')
            ->from('tt_content')
            ->where(
                $queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter($pageId, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('CType', $queryBuilder->createNamedParameter(self::CONTENT_TYPE))
            )
            ->executeQuery();

        $package = $this->scormPackageService->defaultUid($packageUid);
        while ($element = $elements->fetchAssociative()) {
            $settings = $this->settingsOfElement((string)$element['pi_flexform']);
            if (
                // an element for all visitors plays in both modes
                in_array($settings['runtimemode'], [$runtimeMode, 'all'], true)
                && $settings['scrompackage'] > 0
                && $this->scormPackageService->defaultUid($settings['scrompackage']) === $package
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Package and mode an editor chose in a player element (Configuration/FlexForms/ScormPlayerIframe.xml)
     *
     * @return array{scrompackage: int, runtimemode: string}
     */
    private function settingsOfElement(string $flexForm): array
    {
        $settings = ['scrompackage' => 0, 'runtimemode' => ''];
        // <T3FlexForms><data><sheet><language index="lDEF"><field index="settings.x"><value index="vDEF">
        $xml = $flexForm !== '' ? @simplexml_load_string($flexForm) : false;
        foreach ($xml !== false ? $xml->xpath('data/sheet/language[@index="lDEF"]/field') ?: [] : [] as $field) {
            $value = $field->xpath('value[@index="vDEF"]')[0] ?? null;
            if ($value === null) {
                continue;
            }
            if ((string)$field['index'] === 'settings.scrompackage') {
                $settings['scrompackage'] = (int)(string)$value;
            } elseif ((string)$field['index'] === 'settings.runtimemode') {
                $settings['runtimemode'] = trim((string)$value);
            }
        }

        return $settings;
    }
}
