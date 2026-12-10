<?php

declare(strict_types=1);

namespace LMS3\Lms3scormplayer\Tests\Unit\Service;

use LMS3\Lms3scormplayer\Service\SaveRequestGuard;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\UserAspect;
use TYPO3\CMS\Core\Crypto\HashService;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\Authentication\FrontendUserAuthentication;

/**
 * A save request is accepted for a package and a mode the page shows: by the token of the
 * address the player handed out, or by a player element on the page.
 */
final class SaveRequestGuardTest extends TestCase
{
    private mixed $configuration;

    protected function setUp(): void
    {
        $this->configuration = $GLOBALS['TYPO3_CONF_VARS'] ?? null;
        $GLOBALS['TYPO3_CONF_VARS'] = ['SYS' => ['encryptionKey' => str_repeat('k', 96)]];
    }

    protected function tearDown(): void
    {
        GeneralUtility::purgeInstances();
        if ($this->configuration === null) {
            unset($GLOBALS['TYPO3_CONF_VARS']);
        } else {
            $GLOBALS['TYPO3_CONF_VARS'] = $this->configuration;
        }
    }

    #[Test]
    public function theTokenOfTheAddressIsAccepted(): void
    {
        $guard = $this->guard();

        self::assertTrue($guard->isAllowed(5, 7, 'fe', $guard->token(5, 7, 'fe')));
        self::assertTrue($guard->isAllowed(5, 7, 'nonfe', $guard->token(5, 7, 'nonfe')));
    }

    /**
     * @return iterable<string, array{int, int, string}>
     */
    public static function otherRequests(): iterable
    {
        yield 'other page' => [6, 7, 'fe'];
        yield 'other package' => [5, 8, 'fe'];
        yield 'other mode' => [5, 7, 'nonfe'];
    }

    #[Test]
    #[DataProvider('otherRequests')]
    public function aTokenCountsOnlyForItsPagePackageAndMode(int $page, int $package, string $mode): void
    {
        $guard = $this->guard();

        self::assertFalse($guard->isAllowed($page, $package, $mode, $guard->token(5, 7, 'fe')));
    }

    #[Test]
    public function aTokenOfAnotherInstallationDoesNotCount(): void
    {
        $guard = $this->guard();
        $token = $guard->token(5, 7, 'fe');
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['encryptionKey'] = str_repeat('x', 96);

        self::assertFalse($guard->isAllowed(5, 7, 'fe', $token));
    }

    /**
     * @return iterable<string, array{int, int, string}>
     */
    public static function incompleteRequests(): iterable
    {
        yield 'no page' => [0, 7, 'fe'];
        yield 'no package' => [5, 0, 'fe'];
        yield 'negative package' => [5, -7, 'fe'];
        yield 'no mode' => [5, 7, ''];
        yield 'unknown mode' => [5, 7, 'admin'];
    }

    #[Test]
    #[DataProvider('incompleteRequests')]
    public function aRequestWithoutPagePackageOrModeIsRefused(int $page, int $package, string $mode): void
    {
        $guard = $this->guard();

        self::assertFalse($guard->isAllowed($page, $package, $mode, $guard->token($page, $package, $mode)));
    }

    #[Test]
    public function aRequestWithoutAValidTokenIsRefused(): void
    {
        // also where the page has a player element with this package: the element may be hidden from the visitor
        self::assertFalse($this->guard()->isAllowed(5, 7, 'fe', ''));
        self::assertFalse($this->guard()->isAllowed(5, 7, 'nonfe', 'not-a-token'));
    }

    #[Test]
    public function theTokenOfAnotherVisitorDoesNotCount(): void
    {
        $token = $this->guard(42)->token(5, 7, 'fe');

        self::assertTrue($this->guard(42)->isAllowed(5, 7, 'fe', $token));
        self::assertFalse($this->guard(43)->isAllowed(5, 7, 'fe', $token));
        self::assertFalse($this->guard()->isAllowed(5, 7, 'fe', $token));
    }

    /**
     * @param int $user the logged-in frontend user, 0: a guest
     */
    private function guard(int $user = 0): SaveRequestGuard
    {
        $context = new Context();
        if ($user > 0) {
            $frontendUser = $this->createMock(FrontendUserAuthentication::class);
            $frontendUser->user = ['uid' => $user];
            $context->setAspect('frontend.user', new UserAspect($frontendUser));
        }

        return new SaveRequestGuard(new HashService(), $context);
    }
}
