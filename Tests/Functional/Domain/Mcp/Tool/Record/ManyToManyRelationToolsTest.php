<?php

declare(strict_types=1);

namespace In2code\In2mcp\Tests\Functional\Domain\Mcp\Tool\Record;

use In2code\In2mcp\Tests\Functional\AbstractFunctionalTestCase;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Database\Connection;

final class ManyToManyRelationToolsTest extends AbstractFunctionalTestCase
{
    private const NEWS_TABLE = 'tx_news_domain_model_news';
    private const NEWS_WITH_CATEGORIES = 10;
    private const CONTENT_WITH_CATEGORY = 30;
    private const FIRST_CATEGORY = 1;
    private const SECOND_CATEGORY = 2;
    private const THIRD_CATEGORY = 3;
    private const DRAFT_WORKSPACE = 1;

    protected array $coreExtensionsToLoad = ['workspaces'];

    protected array $testExtensionsToLoad = ['in2code/in2mcp', 'georgringer/news'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../../../../Fixtures/Workspaces.csv');
        $this->importCSVDataSet(__DIR__ . '/../../../../Fixtures/Categories.csv');
    }

    #[Test]
    public function getRecordListsTheCategoryUidsInsteadOfTheirNumber(): void
    {
        foreach ([self::ADMIN, self::EDITOR] as $user) {
            $this->loginAs($user);

            $news = $this->callTool('get_record', ['table' => self::NEWS_TABLE, 'uid' => self::NEWS_WITH_CATEGORIES]);

            self::assertSame(
                self::SECOND_CATEGORY . ',' . self::FIRST_CATEGORY,
                $news['record']['categories']
            );
        }
    }

    #[Test]
    public function findRecordsListsTheCategoryUids(): void
    {
        $this->loginAs(self::EDITOR);

        $result = $this->callTool('find_records', ['table' => self::NEWS_TABLE, 'pid' => 2]);

        self::assertSame(
            self::SECOND_CATEGORY . ',' . self::FIRST_CATEGORY,
            $result['records'][0]['categories']
        );
    }

    #[Test]
    public function getPageListsTheCategoryUidsOfAContentElement(): void
    {
        $this->loginAs(self::EDITOR);

        $content = $this->callTool('get_page', ['pageUid' => 2])['content']['colPos_0'];
        $contentElement = array_values(array_filter(
            $content,
            static fn (array $element): bool => (int)$element['uid'] === self::CONTENT_WITH_CATEGORY
        ))[0];

        self::assertSame((string)self::THIRD_CATEGORY, $contentElement['categories']);
    }

    #[Test]
    public function createRecordTakesOverTheCategoriesOfAnotherRecord(): void
    {
        $this->loginAs(self::EDITOR);
        $categories = $this->callTool(
            'get_record',
            ['table' => self::NEWS_TABLE, 'uid' => self::NEWS_WITH_CATEGORIES]
        )['record']['categories'];

        $result = $this->callTool('create_record', [
            'table' => self::NEWS_TABLE,
            'pid' => 2,
            'fields' => ['title' => 'New news', 'categories' => $categories],
        ]);

        $news = $this->callTool('get_record', ['table' => self::NEWS_TABLE, 'uid' => $result['uid']]);
        self::assertSame($categories, $news['record']['categories']);
        self::assertSame(2, (int)$this->getRow(self::NEWS_TABLE, $result['uid'])['categories']);
    }

    #[Test]
    public function updateRecordReplacesTheCategories(): void
    {
        $this->loginAs(self::EDITOR);

        $this->callTool('update_record', [
            'table' => self::NEWS_TABLE,
            'uid' => self::NEWS_WITH_CATEGORIES,
            'fields' => ['categories' => (string)self::THIRD_CATEGORY],
        ]);

        $news = $this->callTool('get_record', ['table' => self::NEWS_TABLE, 'uid' => self::NEWS_WITH_CATEGORIES]);
        self::assertSame((string)self::THIRD_CATEGORY, $news['record']['categories']);
        self::assertSame([self::THIRD_CATEGORY], $this->getCategoriesOfNewsInDatabase(self::NEWS_WITH_CATEGORIES));
    }

    #[Test]
    public function categoriesChangedInAWorkspaceAreShownThereOnly(): void
    {
        $this->loginAs(self::EDITOR);
        $this->callTool('switch_workspace', ['workspaceId' => self::DRAFT_WORKSPACE]);

        $this->callTool('update_content_element', [
            'contentUid' => self::CONTENT_WITH_CATEGORY,
            'fields' => ['categories' => self::FIRST_CATEGORY . ',' . self::SECOND_CATEGORY],
        ]);

        $draft = $this->callTool('get_record', ['table' => 'tt_content', 'uid' => self::CONTENT_WITH_CATEGORY]);
        self::assertSame(self::FIRST_CATEGORY . ',' . self::SECOND_CATEGORY, $draft['record']['categories']);
        $this->callTool('switch_workspace', ['workspaceId' => 0]);
        $live = $this->callTool('get_record', ['table' => 'tt_content', 'uid' => self::CONTENT_WITH_CATEGORY]);
        self::assertSame((string)self::THIRD_CATEGORY, $live['record']['categories']);
    }

    /**
     * @return list<int>
     */
    private function getCategoriesOfNewsInDatabase(int $newsUid): array
    {
        $queryBuilder = $this->getConnectionPool()->getQueryBuilderForTable('sys_category_record_mm');
        $categories = $queryBuilder
            ->select('uid_local')
            ->from('sys_category_record_mm')
            ->where(
                $queryBuilder->expr()->eq(
                    'uid_foreign',
                    $queryBuilder->createNamedParameter($newsUid, Connection::PARAM_INT)
                ),
                $queryBuilder->expr()->eq('tablenames', $queryBuilder->createNamedParameter(self::NEWS_TABLE)),
                $queryBuilder->expr()->eq('fieldname', $queryBuilder->createNamedParameter('categories'))
            )
            ->executeQuery()
            ->fetchFirstColumn();
        return array_map('intval', $categories);
    }

    /**
     * @return array<string, mixed>
     */
    private function getRow(string $table, int $uid): array
    {
        return (array)$this->getConnectionPool()->getConnectionForTable($table)->select(['*'], $table, ['uid' => $uid])
            ->fetchAssociative();
    }
}
