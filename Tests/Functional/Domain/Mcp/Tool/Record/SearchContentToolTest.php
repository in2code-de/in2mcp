<?php

declare(strict_types=1);

namespace In2code\In2mcp\Tests\Functional\Domain\Mcp\Tool\Record;

use In2code\In2mcp\Exception\ClientFacingException;
use In2code\In2mcp\Tests\Functional\AbstractFunctionalTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\ConnectionPool;

final class SearchContentToolTest extends AbstractFunctionalTestCase
{
    private const DRAFT_WORKSPACE = 1;
    private const INVALID_SEARCH_TERM = 1798020000;
    private const OFFSET_WITHOUT_TABLE = 1798020004;
    private const PAGE_NOT_VISIBLE = 1798020008;

    protected array $coreExtensionsToLoad = ['workspaces'];

    protected array $testExtensionsToLoad = ['georgringer/news', 'in2code/in2mcp'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../../../../Fixtures/News.csv');
        $this->importCSVDataSet(__DIR__ . '/../../../../Fixtures/Workspaces.csv');
    }

    #[Test]
    public function searchContentFindsRecordsOfEveryTableForAnAdministrator(): void
    {
        $this->loginAs(self::ADMIN);

        $result = $this->callTool('search_content', ['searchTerm' => 'outside MOUNT']);

        self::assertSame(
            ['pages' => [4], 'tt_content' => [3], 'tx_news_domain_model_news' => [2]],
            $this->getUids($result)
        );
        self::assertNotContains('be_users', $result['searchedTables']);
    }

    #[Test]
    public function searchContentFindsOnlyRecordsInsideOfTheMountOfAnEditor(): void
    {
        $this->loginAs(self::EDITOR);

        self::assertSame(
            ['tx_news_domain_model_news' => [1]],
            $this->getUids($this->callTool('search_content', ['searchTerm' => 'mount']))
        );
        self::assertSame([], $this->getUids($this->callTool('search_content', ['searchTerm' => 'readable'])));
    }

    #[Test]
    public function searchContentSearchesOnlyTheTablesOfAnEditor(): void
    {
        $this->loginAs(self::EDITOR);

        $searchedTables = $this->callTool('search_content', ['searchTerm' => 'mount'])['searchedTables'];

        self::assertContains('tt_content', $searchedTables);
        self::assertNotContains('sys_category', $searchedTables);
    }

    #[Test]
    public function searchContentDoesNotSearchAnExcludeFieldTheEditorMayNotRead(): void
    {
        $arguments = ['searchTerm' => 'Subline', 'tables' => ['pages']];

        $this->loginAs(self::ADMIN);
        self::assertSame(['pages' => [3]], $this->getUids($this->callTool('search_content', $arguments)));

        $this->loginAs(self::EDITOR);
        self::assertSame([], $this->getUids($this->callTool('search_content', $arguments)));
    }

    #[Test]
    public function searchContentReturnsAnExcerptWithoutMarkup(): void
    {
        $this->loginAs(self::EDITOR);

        $result = $this->callTool('search_content', ['searchTerm' => 'first', 'tables' => ['tt_content']]);

        self::assertSame([
            'uid' => 1,
            'pageUid' => 2,
            'title' => 'First element',
            'languageId' => 0,
            'matches' => ['header' => 'First element', 'bodytext' => 'First'],
        ], $result['results'][0]['records'][0]);
    }

    #[Test]
    public function searchContentIgnoresAFieldTheRecordTypeDoesNotHave(): void
    {
        $this->loginAs(self::ADMIN);
        $this->get(ConnectionPool::class)->getConnectionForTable('tt_content')
            ->update('tt_content', ['CType' => 'header'], ['uid' => 1]);

        self::assertSame([], $this->getUids($this->callTool('search_content', ['searchTerm' => '<p>First'])));
    }

    #[Test]
    public function searchContentTreatsWildcardsAsText(): void
    {
        $this->loginAs(self::ADMIN);

        self::assertSame([], $this->getUids($this->callTool('search_content', ['searchTerm' => 'F%t'])));
    }

    #[Test]
    public function searchContentIsRestrictedToAPageAndThePagesBelow(): void
    {
        $this->loginAs(self::ADMIN);
        $arguments = ['searchTerm' => 'element', 'tables' => ['tt_content', 'pages']];

        self::assertSame(
            ['tt_content' => [2, 1]],
            $this->getUids($this->callTool('search_content', $arguments + ['pageUid' => 1]))
        );
        self::assertSame([], $this->getUids($this->callTool('search_content', $arguments + ['pageUid' => 3])));
        self::assertSame(
            ['pages' => [3]],
            $this->getUids($this->callTool('search_content', ['searchTerm' => 'contact', 'pageUid' => 1]))
        );
    }

    #[Test]
    public function searchContentFindsATranslatedPageUnderItsPage(): void
    {
        $this->loginAs(self::ADMIN);
        $this->callTool('localize_record', ['table' => 'pages', 'uid' => 2, 'languageId' => 1]);

        $result = $this->callTool('search_content', ['searchTerm' => 'about', 'pageUid' => 2, 'languageId' => 1]);

        self::assertSame(2, $result['results'][0]['records'][0]['pageUid']);
        self::assertSame(1, $result['results'][0]['records'][0]['languageId']);
    }

    #[Test]
    public function searchContentPagesThroughATable(): void
    {
        $this->loginAs(self::EDITOR);
        $arguments = ['searchTerm' => 'element', 'tables' => ['tt_content'], 'limit' => 1];

        $first = $this->callTool('search_content', $arguments);
        $second = $this->callTool(
            'search_content',
            $arguments + ['offset' => $first['results'][0]['nextOffset']]
        );

        self::assertSame(['tt_content' => [2]], $this->getUids($first));
        self::assertSame(['tt_content' => [1]], $this->getUids($second));
        self::assertNull($second['results'][0]['nextOffset']);
    }

    public static function offsetScopeDataProvider(): array
    {
        return [
            'every page' => [0],
            'page with the pages below' => [1],
        ];
    }

    #[Test]
    #[DataProvider('offsetScopeDataProvider')]
    public function nextOffsetDoesNotCountMatchesTheEditorMayNotSee(int $pageUid): void
    {
        $this->createMatchesTheEditorMayNotSee();
        $this->loginAs(self::EDITOR);
        $arguments = ['searchTerm' => 'needle', 'tables' => ['tt_content'], 'limit' => 1, 'pageUid' => $pageUid];

        $first = $this->callTool('search_content', $arguments);
        $second = $this->callTool('search_content', $arguments + ['offset' => 1]);

        self::assertSame(['tt_content' => [130]], $this->getUids($first));
        self::assertSame(1, $first['results'][0]['nextOffset']);
        self::assertSame(['tt_content' => [110]], $this->getUids($second));
        self::assertNull($second['results'][0]['nextOffset']);
    }

    #[Test]
    public function anEditorWithoutReadablePageFindsNothing(): void
    {
        $this->get(ConnectionPool::class)->getConnectionForTable('be_groups')
            ->update('be_groups', ['db_mountpoints' => ''], ['uid' => 1]);
        $this->loginAs(self::EDITOR);

        self::assertSame([], $this->callTool('search_content', ['searchTerm' => 'element'])['results']);
    }

    #[Test]
    public function searchContentSearchesTheDraftsOfAWorkspace(): void
    {
        $this->loginAs(self::EDITOR);
        $this->callTool('switch_workspace', ['workspaceId' => self::DRAFT_WORKSPACE]);
        $this->callTool('update_content_element', ['contentUid' => 1, 'fields' => ['header' => 'Drafted title']]);
        $this->callTool('delete_record', ['table' => 'tt_content', 'uid' => 2]);
        $newUid = $this->callTool(
            'create_content_element',
            ['pageUid' => 2, 'contentType' => 'text', 'fields' => ['header' => 'Brandnew title']]
        )['contentUid'];

        self::assertSame(['tt_content' => [1]], $this->getUids($this->search('drafted')));
        self::assertSame(['tt_content' => [$newUid]], $this->getUids($this->search('brandnew')));
        self::assertSame([], $this->getUids($this->search('element')));

        $this->callTool('switch_workspace', ['workspaceId' => 0]);
        self::assertSame([], $this->getUids($this->search('drafted')));
        self::assertSame(['tt_content' => [2, 1]], $this->getUids($this->search('element')));
    }

    public static function refusedArgumentsDataProvider(): array
    {
        return [
            'empty search term' => [['searchTerm' => ' '], self::INVALID_SEARCH_TERM],
            'too many words' => [['searchTerm' => 'a b c d e f g h i j k'], self::INVALID_SEARCH_TERM],
            'offset without table' => [['searchTerm' => 'a', 'offset' => 1], self::OFFSET_WITHOUT_TABLE],
            'page outside of the mount' => [['searchTerm' => 'a', 'pageUid' => 4], self::PAGE_NOT_VISIBLE],
            'denied table' => [['searchTerm' => 'a', 'tables' => ['be_users']], 1756801012],
            'table without permission' => [['searchTerm' => 'a', 'tables' => ['sys_category']], 1756801000],
            'language without permission' => [['searchTerm' => 'a', 'languageId' => 1], 1756802600],
        ];
    }

    /**
     * @param array<string, mixed> $arguments
     */
    #[Test]
    #[DataProvider('refusedArgumentsDataProvider')]
    public function searchContentRefusesInvalidArguments(array $arguments, int $exceptionCode): void
    {
        $this->loginAs(self::EDITOR);

        $this->expectException(ClientFacingException::class);
        $this->expectExceptionCode($exceptionCode);
        $this->callTool('search_content', $arguments);
    }

    // Around the two elements 110 and 130 the editor may see, the newest match comes first
    private function createMatchesTheEditorMayNotSee(): void
    {
        $connection = $this->get(ConnectionPool::class)->getConnectionForTable('tt_content');
        $connection->insert('pages', [
            'uid' => 6,
            'pid' => 5,
            'title' => 'Readable below a page that is not',
            'perms_everybody' => 31,
        ]);
        $pageAndLanguage = [
            100 => [4, 0],
            101 => [5, 0],
            102 => [6, 0],
            103 => [2, 1],
            110 => [2, 0],
            120 => [4, 0],
            121 => [5, 0],
            122 => [6, 0],
            123 => [2, 1],
            130 => [2, 0],
        ];
        foreach ($pageAndLanguage as $uid => [$pageUid, $languageId]) {
            $connection->insert('tt_content', [
                'uid' => $uid,
                'pid' => $pageUid,
                'sys_language_uid' => $languageId,
                'CType' => 'text',
                'header' => 'needle',
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function search(string $searchTerm): array
    {
        return $this->callTool('search_content', ['searchTerm' => $searchTerm, 'tables' => ['tt_content']]);
    }

    /**
     * @param array<string, mixed> $result
     * @return array<string, list<int>>
     */
    private function getUids(array $result): array
    {
        return array_map(
            static fn (array $records): array => array_column($records, 'uid'),
            array_column($result['results'], 'records', 'table')
        );
    }
}
