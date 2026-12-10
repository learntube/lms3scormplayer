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

use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Crypto\HashService;

/**
 * Which save requests the player accepts: only for a package and a mode
 * (logged-in learner or guest) it has shown on that page itself, to that visitor.
 *
 * The address the player hands to the browser carries a token for the page,
 * the package, the mode and the frontend user. The player element renders it
 * (not cached) only where TYPO3 and the access rules show the element to the
 * visitor, so the token carries that decision; another visitor's token does
 * not count. Without it, anyone could save state for any package through any page.
 */
class SaveRequestGuard
{
    public const TOKEN_PARAMETER = 'saveToken';

    private const SECRET = 'lms3scormplayer/save';

    public function __construct(
        private readonly HashService $hashService,
        private readonly Context $context,
    ) {}

    public function token(int $pageId, int $packageUid, string $runtimeMode): string
    {
        $user = (int)$this->context->getPropertyFromAspect('frontend.user', 'id', 0);

        return $this->hashService->hmac($pageId . '|' . $packageUid . '|' . $runtimeMode . '|' . $user, self::SECRET);
    }

    public function isAllowed(int $pageId, int $packageUid, string $runtimeMode, string $token): bool
    {
        if ($pageId <= 0 || $packageUid <= 0 || !in_array($runtimeMode, ['fe', 'nonfe'], true)) {
            return false;
        }

        return $token !== '' && hash_equals($this->token($pageId, $packageUid, $runtimeMode), $token);
    }
}
