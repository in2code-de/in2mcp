<?php

declare(strict_types=1);

namespace In2code\In2mcp\Tests\Functional\Domain\Mcp\Tool\Record;

use In2code\In2mcp\Exception\ClientFacingException;
use In2code\In2mcp\Tests\Functional\AbstractFunctionalTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;

final class CopyRecordToolTest extends AbstractFunctionalTestCase
{
    private const REFUSED_PAGE_COPY = 1797500400;
    private const ONLY_PAGES_HAVE_SUBPAGES = 1797500408;
    private const NOT_EXACTLY_ONE_TARGET = 1756800900;
    private const COPY_LEVELS = 'copyLevels';

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../../../../Fixtures/CopyRecord.csv');
    }

    public static function userDataProvider(): array
    {
        return [
            'administrator' => [self::ADMIN],
            'editor' => [self::EDITOR],
        ];
    }

    #[Test]
    #[DataProvider('userDataProvider')]
    public function copyRecordPutsTheCopyBehindTheOriginal(int $userUid): void
    {
        $this->loginAs($userUid);

        $result = $this->callTool('copy_record', ['table' => 'tt_content', 'uid' => 1, 'afterRecordUid' => 1]);

        self::assertStringStartsWith('First element', $result['record']['header']);
        self::assertSame([1, $result['copyUid'], 2], $this->findUidsOnPage('tt_content', 2));
    }

    #[Test]
    #[DataProvider('userDataProvider')]
    public function copyRecordAppendsAtTheEndOfTheTargetColumn(int $userUid): void
    {
        $this->loginAs($userUid);

        $target = ['table' => 'tt_content', 'intoPageUid' => 3, 'colPos' => 2];
        $first = $this->callTool('copy_record', [...$target, 'uid' => 1]);
        $second = $this->callTool('copy_record', [...$target, 'uid' => 2]);

        self::assertSame(2, (int)$first['record']['colPos']);
        self::assertSame([$first['copyUid'], $second['copyUid']], $this->findUidsOnPage('tt_content', 3));
        self::assertSame([1, 2], $this->findUidsOnPage('tt_content', 2), 'The originals stay where they are');
    }

    #[Test]
    public function copyRecordPutsTheCopyAtTheStartWhenAsked(): void
    {
        $this->loginAs(self::EDITOR);

        $result = $this->callTool(
            'copy_record',
            ['table' => 'tt_content', 'uid' => 2, 'intoPageUid' => 2, 'position' => 'start']
        );

        self::assertSame([$result['copyUid'], 1, 2], $this->findUidsOnPage('tt_content', 2));
    }

    #[Test]
    #[DataProvider('userDataProvider')]
    public function copyRecordCopiesAPageWithItsContentButWithoutItsSubpages(int $userUid): void
    {
        $this->loginAs($userUid);

        $result = $this->callTool('copy_record', ['table' => 'pages', 'uid' => 2, 'intoPageUid' => 3]);

        self::assertSame(3, (int)$result['record']['pid']);
        self::assertSame(['First element', 'Second element'], $this->findHeadersOnPage($result['copyUid']));
        self::assertSame([], $this->findUidsOnPage('pages', $result['copyUid']));
    }

    #[Test]
    #[DataProvider('userDataProvider')]
    public function copyRecordCopiesTheSubpagesWhenAsked(int $userUid): void
    {
        $this->loginAs($userUid);

        $result = $this->callTool(
            'copy_record',
            ['table' => 'pages', 'uid' => 2, 'intoPageUid' => 3, 'withSubpages' => true]
        );

        $subpageUids = $this->findUidsOnPage('pages', $result['copyUid']);
        self::assertCount(1, $subpageUids);
        self::assertSame(['Team element'], $this->findHeadersOnPage($subpageUids[0]));
    }

    #[Test]
    public function copyRecordLeavesTheCopyLevelsOfTheUserUntouched(): void
    {
        $this->loginAs(self::EDITOR);
        $GLOBALS['BE_USER']->uc[self::COPY_LEVELS] = 3;

        $this->callTool('copy_record', ['table' => 'pages', 'uid' => 2, 'intoPageUid' => 3]);

        self::assertSame(3, $GLOBALS['BE_USER']->uc[self::COPY_LEVELS]);
    }

    #[Test]
    public function copyRecordAddsNoCopyLevelsToAUserWithoutThem(): void
    {
        $this->loginAs(self::EDITOR);
        unset($GLOBALS['BE_USER']->uc[self::COPY_LEVELS]);

        $this->callTool(
            'copy_record',
            ['table' => 'pages', 'uid' => 2, 'intoPageUid' => 3, 'withSubpages' => true]
        );

        self::assertArrayNotHasKey(self::COPY_LEVELS, $GLOBALS['BE_USER']->uc);
    }

    #[Test]
    public function copyRecordRefusesASourceOutsideOfTheMount(): void
    {
        $this->loginAs(self::EDITOR);

        $this->expectException(ClientFacingException::class);
        $this->callTool('copy_record', ['table' => 'tt_content', 'uid' => 3, 'intoPageUid' => 2]);
    }

    #[Test]
    public function copyRecordRefusesATargetOutsideOfTheMount(): void
    {
        $this->loginAs(self::EDITOR);

        $this->expectException(ClientFacingException::class);
        $this->callTool('copy_record', ['table' => 'tt_content', 'uid' => 1, 'intoPageUid' => 4]);
    }

    #[Test]
    public function copyRecordRefusesAPageWithFrontendUsersOnASubpageForAnAdministrator(): void
    {
        $this->insertRecord('fe_users', ['pid' => 6, 'username' => 'visitor']);
        $this->loginAs(self::ADMIN);

        try {
            $this->callTool(
                'copy_record',
                ['table' => 'pages', 'uid' => 2, 'intoPageUid' => 3, 'withSubpages' => true]
            );
            self::fail('The page was copied along with its frontend users');
        } catch (ClientFacingException $exception) {
            self::assertSame(self::REFUSED_PAGE_COPY, $exception->getCode());
            self::assertStringContainsString('fe_users', $exception->getMessage());
        }
        self::assertSame(1, $this->countRecords('fe_users'));
        self::assertSame([6], $this->findUidsOnPage('pages', 2), 'Nothing of the page was copied');
    }

    #[Test]
    public function copyRecordCopiesAPageWithoutTheSubpageThatHoldsFrontendUsers(): void
    {
        $this->insertRecord('fe_users', ['pid' => 6, 'username' => 'visitor']);
        $this->loginAs(self::ADMIN);

        $result = $this->callTool('copy_record', ['table' => 'pages', 'uid' => 2, 'intoPageUid' => 3]);

        self::assertGreaterThan(0, $result['copyUid']);
        self::assertSame(1, $this->countRecords('fe_users'));
    }

    #[Test]
    public function copyRecordCopiesAPageWithFrontendUsersForAnEditorWhoCanNotCopyThem(): void
    {
        $this->insertRecord('fe_users', ['pid' => 2, 'username' => 'visitor']);
        $this->loginAs(self::EDITOR);

        $result = $this->callTool('copy_record', ['table' => 'pages', 'uid' => 2, 'intoPageUid' => 3]);

        self::assertSame(['First element', 'Second element'], $this->findHeadersOnPage($result['copyUid']));
        self::assertSame(1, $this->countRecords('fe_users'));
    }

    #[Test]
    public function copyRecordRefusesAPageWithTypoScriptForAnAdministrator(): void
    {
        $this->insertRecord('sys_template', ['pid' => 2, 'title' => 'Site', 'root' => 1]);
        $this->loginAs(self::ADMIN);

        $this->expectException(ClientFacingException::class);
        $this->expectExceptionCode(self::REFUSED_PAGE_COPY);
        $this->callTool('copy_record', ['table' => 'pages', 'uid' => 2, 'intoPageUid' => 3]);
    }

    #[Test]
    public function copyRecordRefusesAPageWithRecordsOfAConfiguredDeniedTable(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['in2mcp']['deniedTables'] = 'tt_cont*';
        $this->loginAs(self::ADMIN);

        $this->expectException(ClientFacingException::class);
        $this->expectExceptionCode(self::REFUSED_PAGE_COPY);
        $this->callTool('copy_record', ['table' => 'pages', 'uid' => 2, 'intoPageUid' => 3]);
    }

    #[Test]
    public function copyRecordRequiresExactlyOneTarget(): void
    {
        $this->loginAs(self::EDITOR);

        $this->expectException(ClientFacingException::class);
        $this->expectExceptionCode(self::NOT_EXACTLY_ONE_TARGET);
        $this->callTool(
            'copy_record',
            ['table' => 'tt_content', 'uid' => 1, 'intoPageUid' => 2, 'afterRecordUid' => 2]
        );
    }

    #[Test]
    public function copyRecordRefusesSubpagesOfAContentElement(): void
    {
        $this->loginAs(self::EDITOR);

        $this->expectException(ClientFacingException::class);
        $this->expectExceptionCode(self::ONLY_PAGES_HAVE_SUBPAGES);
        $this->callTool(
            'copy_record',
            ['table' => 'tt_content', 'uid' => 1, 'intoPageUid' => 3, 'withSubpages' => true]
        );
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function insertRecord(string $table, array $fields): void
    {
        $this->getConnectionPool()->getConnectionForTable($table)->insert($table, $fields);
    }

    private function countRecords(string $table): int
    {
        return $this->getConnectionPool()->getConnectionForTable($table)->count('*', $table, ['deleted' => 0]);
    }

    /**
     * @return list<int>
     */
    private function findUidsOnPage(string $table, int $pageUid): array
    {
        $queryBuilder = $this->getQueryBuilderWithHiddenRecords($table);
        $uids = $queryBuilder
            ->select('uid')
            ->from($table)
            ->where(
                $queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter($pageUid, Connection::PARAM_INT))
            )
            ->orderBy('sorting')
            ->executeQuery()
            ->fetchFirstColumn();
        return array_map('intval', $uids);
    }

    /**
     * @return list<string>
     */
    private function findHeadersOnPage(int $pageUid): array
    {
        $queryBuilder = $this->getQueryBuilderWithHiddenRecords('tt_content');
        $headers = $queryBuilder
            ->select('header')
            ->from('tt_content')
            ->where(
                $queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter($pageUid, Connection::PARAM_INT))
            )
            ->orderBy('sorting')
            ->executeQuery()
            ->fetchFirstColumn();
        return array_map('strval', $headers);
    }

    // TYPO3 hides a copy depending on the configuration of the table
    private function getQueryBuilderWithHiddenRecords(string $table): QueryBuilder
    {
        $queryBuilder = $this->getConnectionPool()->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll()->add(new DeletedRestriction());
        return $queryBuilder;
    }
}
