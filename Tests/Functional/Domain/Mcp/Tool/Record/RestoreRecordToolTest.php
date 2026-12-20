<?php

declare(strict_types=1);

namespace In2code\In2mcp\Tests\Functional\Domain\Mcp\Tool\Record;

use In2code\In2mcp\Exception\ClientFacingException;
use In2code\In2mcp\Tests\Functional\AbstractFunctionalTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class RestoreRecordToolTest extends AbstractFunctionalTestCase
{
    private const NOT_DELETED = 1797500800;
    private const NOT_LIVE = 1797500801;
    private const OUTSIDE_OF_THE_MOUNT = 1797500802;
    private const PAGE_DELETED = 1797500804;
    private const PAGE_NOT_DELETABLE = 1797500805;
    private const DRAFT_WORKSPACE = 1;
    private const PAGE_WITH_CONTENT = 2;

    protected array $coreExtensionsToLoad = ['workspaces'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../../../../Fixtures/Workspaces.csv');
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
    public function restoreRecordBringsBackADeletedContentElement(int $userUid): void
    {
        $this->loginAs($userUid);
        $this->callTool('delete_record', ['table' => 'tt_content', 'uid' => 2]);

        $result = $this->callTool('restore_record', ['table' => 'tt_content', 'uid' => 2]);

        self::assertTrue($result['restored']);
        self::assertSame(['tt_content' => [2]], $result['restoredRecords']);
        $record = $this->callTool('get_record', ['table' => 'tt_content', 'uid' => 2]);
        self::assertSame('Second element', $record['record']['header']);
    }

    #[Test]
    #[DataProvider('userDataProvider')]
    public function restoringAPageBringsBackItsSubpagesAndContent(int $userUid): void
    {
        $this->loginAs($userUid);
        $subpage = $this->callTool('create_page', ['parentPageUid' => self::PAGE_WITH_CONTENT, 'title' => 'Subpage']);
        $subpageUid = (int)$subpage['page']['uid'];
        $this->callTool('delete_record', ['table' => 'pages', 'uid' => self::PAGE_WITH_CONTENT]);

        $result = $this->callTool('restore_record', ['table' => 'pages', 'uid' => self::PAGE_WITH_CONTENT]);

        self::assertSame([self::PAGE_WITH_CONTENT, $subpageUid], $result['restoredRecords']['pages']);
        self::assertSame([1, 2], $result['restoredRecords']['tt_content']);
        $page = $this->callTool('get_page', ['pageUid' => self::PAGE_WITH_CONTENT]);
        self::assertSame([1, 2], array_map('intval', array_column($page['content']['colPos_0'], 'uid')));
        self::assertSame('Subpage', $this->callTool('get_page', ['pageUid' => $subpageUid])['page']['title']);
    }

    #[Test]
    public function restoringAPageLeavesAnElementDeletedBeforeDeleted(): void
    {
        $this->loginAs(self::EDITOR);
        $this->callTool('delete_record', ['table' => 'tt_content', 'uid' => 1]);
        $this->callTool('delete_record', ['table' => 'pages', 'uid' => self::PAGE_WITH_CONTENT]);

        $result = $this->callTool('restore_record', ['table' => 'pages', 'uid' => self::PAGE_WITH_CONTENT]);

        self::assertSame([2], $result['restoredRecords']['tt_content']);
        $page = $this->callTool('get_page', ['pageUid' => self::PAGE_WITH_CONTENT]);
        self::assertSame([2], array_map('intval', array_column($page['content']['colPos_0'], 'uid')));
    }

    #[Test]
    public function restoreRecordRefusesARecordThatIsNotDeleted(): void
    {
        $this->loginAs(self::EDITOR);

        $this->expectException(ClientFacingException::class);
        $this->expectExceptionCode(self::NOT_DELETED);
        $this->callTool('restore_record', ['table' => 'tt_content', 'uid' => 1]);
    }

    #[Test]
    public function restoreRecordRefusesARecordOnADeletedPage(): void
    {
        $this->loginAs(self::EDITOR);
        $this->callTool('delete_record', ['table' => 'pages', 'uid' => self::PAGE_WITH_CONTENT]);

        $this->expectException(ClientFacingException::class);
        $this->expectExceptionCode(self::PAGE_DELETED);
        $this->callTool('restore_record', ['table' => 'tt_content', 'uid' => 1]);
    }

    #[Test]
    public function restoreRecordRefusesARecordOutsideOfTheMount(): void
    {
        $this->markDeleted('tt_content', 3);
        $this->loginAs(self::EDITOR);

        $this->expectException(ClientFacingException::class);
        $this->expectExceptionCode(self::OUTSIDE_OF_THE_MOUNT);
        $this->callTool('restore_record', ['table' => 'tt_content', 'uid' => 3]);
    }

    #[Test]
    public function restoreRecordRefusesAPageWithoutPermission(): void
    {
        $this->markDeleted('pages', 5);
        $this->loginAs(self::EDITOR);

        $this->expectException(ClientFacingException::class);
        $this->expectExceptionCode(self::PAGE_NOT_DELETABLE);
        $this->callTool('restore_record', ['table' => 'pages', 'uid' => 5]);
    }

    #[Test]
    public function restoreRecordRefusesADeniedTable(): void
    {
        $this->loginAs(self::ADMIN);

        $this->expectException(ClientFacingException::class);
        $this->callTool('restore_record', ['table' => 'be_users', 'uid' => 3]);
    }

    #[Test]
    public function restoreRecordRefusesAWorkspace(): void
    {
        $this->loginAs(self::ADMIN);
        $this->callTool('delete_record', ['table' => 'tt_content', 'uid' => 2]);
        $this->callTool('switch_workspace', ['workspaceId' => self::DRAFT_WORKSPACE]);

        $this->expectException(ClientFacingException::class);
        $this->expectExceptionCode(self::NOT_LIVE);
        $this->callTool('restore_record', ['table' => 'tt_content', 'uid' => 2]);
    }

    private function markDeleted(string $table, int $uid): void
    {
        $this->getConnectionPool()->getConnectionForTable($table)->update($table, ['deleted' => 1], ['uid' => $uid]);
    }
}
