<?php

declare(strict_types=1);

namespace LMS3\Lms3scormplayer\Tests\Unit\Service;

use Doctrine\DBAL\Result;
use LMS3\Lms3scormplayer\Service\SaveRequestGuard;
use LMS3\Lms3scormplayer\Service\ScormPackageService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Crypto\HashService;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Expression\ExpressionBuilder;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Database\Query\Restriction\FrontendRestrictionContainer;
use TYPO3\CMS\Core\Utility\GeneralUtility;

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
    public function theTokenOfTheAddressIsAcceptedWithoutLookingAtThePage(): void
    {
        $guard = $this->guard(null);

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
        $guard = $this->guard([]);

        self::assertFalse($guard->isAllowed($page, $package, $mode, $guard->token(5, 7, 'fe')));
    }

    #[Test]
    public function aTokenOfAnotherInstallationDoesNotCount(): void
    {
        $guard = $this->guard([]);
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
        $guard = $this->guard(null);

        self::assertFalse($guard->isAllowed($page, $package, $mode, $guard->token($page, $package, $mode)));
    }

    #[Test]
    public function withoutATokenAPlayerElementOnThePageDecides(): void
    {
        $elements = [self::element(3, 'nonfe'), self::element(7, 'fe')];

        self::assertTrue($this->guard($elements)->isAllowed(5, 7, 'fe', ''));
        self::assertTrue($this->guard($elements)->isAllowed(5, 3, 'nonfe', 'not-a-token'));
        self::assertFalse($this->guard($elements)->isAllowed(5, 7, 'nonfe', ''));
        self::assertFalse($this->guard($elements)->isAllowed(5, 3, 'fe', ''));
        self::assertFalse($this->guard($elements)->isAllowed(5, 8, 'fe', ''));
        self::assertFalse($this->guard([])->isAllowed(5, 7, 'fe', ''));
    }

    #[Test]
    public function anElementForAllVisitorsPlaysInBothModes(): void
    {
        $elements = [self::element(7, 'all')];

        self::assertTrue($this->guard($elements)->isAllowed(5, 7, 'fe', ''));
        self::assertTrue($this->guard($elements)->isAllowed(5, 7, 'nonfe', ''));
        // "all" is no mode of a save: the player sends the mode it chose for the visitor
        self::assertFalse($this->guard($elements)->isAllowed(5, 7, 'all', ''));
        self::assertFalse($this->guard($elements)->isAllowed(5, 8, 'fe', ''));
    }

    #[Test]
    public function anElementWithATranslationOfThePackageCounts(): void
    {
        // record 70 is a translation of package 7
        self::assertTrue($this->guard([self::element(70, 'fe')], [70 => 7])->isAllowed(5, 7, 'fe', ''));
        self::assertTrue($this->guard([self::element(7, 'fe')], [70 => 7])->isAllowed(5, 70, 'fe', ''));
    }

    #[Test]
    public function anElementWithoutReadableSettingsDoesNotCount(): void
    {
        $elements = ['', '<broken', '<T3FlexForms><data></data></T3FlexForms>', self::element(0, 'fe')];

        self::assertFalse($this->guard($elements)->isAllowed(5, 7, 'fe', ''));
    }

    private static function element(int $package, string $mode): string
    {
        return '<?xml version="1.0" encoding="utf-8" standalone="yes" ?>
<T3FlexForms>
    <data>
        <sheet index="sDEF">
            <language index="lDEF">
                <field index="settings.scrompackage">
                    <value index="vDEF">' . $package . '</value>
                </field>
                <field index="settings.runtimemode">
                    <value index="vDEF">' . $mode . '</value>
                </field>
            </language>
        </sheet>
    </data>
</T3FlexForms>';
    }

    /**
     * @param list<string>|null $elementsOnPage settings of the player elements on the page, null: the page must not be read
     * @param array<int, int> $translations package record => its record of the default language
     */
    private function guard(?array $elementsOnPage, array $translations = []): SaveRequestGuard
    {
        $connectionPool = $this->createMock(ConnectionPool::class);
        if ($elementsOnPage === null) {
            $connectionPool->expects(self::never())->method('getQueryBuilderForTable');
        } else {
            $rows = array_map(static fn(string $flexForm): array => ['pi_flexform' => $flexForm], $elementsOnPage);
            $rows[] = false;
            $result = $this->createMock(Result::class);
            $result->method('fetchAssociative')->willReturnOnConsecutiveCalls(...$rows);
            $expressionBuilder = $this->createMock(ExpressionBuilder::class);
            $expressionBuilder->method('eq')->willReturn('1=1');
            $queryBuilder = $this->createMock(QueryBuilder::class);
            $queryBuilder->method('select')->willReturnSelf();
            $queryBuilder->method('from')->willReturnSelf();
            $queryBuilder->method('where')->willReturnSelf();
            $queryBuilder->method('expr')->willReturn($expressionBuilder);
            $queryBuilder->method('createNamedParameter')->willReturn(':value');
            $queryBuilder->method('executeQuery')->willReturn($result);
            $connectionPool->method('getQueryBuilderForTable')->with('tt_content')->willReturn($queryBuilder);
            // the restrictions of the frontend need the whole of TYPO3: the guard gets this one instead
            GeneralUtility::addInstance(
                FrontendRestrictionContainer::class,
                $this->createMock(FrontendRestrictionContainer::class)
            );
        }
        $packages = $this->createMock(ScormPackageService::class);
        $packages->method('defaultUid')->willReturnCallback(static fn(int $uid): int => $translations[$uid] ?? $uid);

        return new SaveRequestGuard(new HashService(), $connectionPool, $packages);
    }
}
