<?php

declare(strict_types=1);

namespace In2code\In2mcp\Tests\Functional\Domain\Mcp\Tool\Workspace;

use In2code\In2mcp\Exception\ClientFacingException;
use In2code\In2mcp\Tests\Functional\AbstractFunctionalTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class WorkspaceChangesToolTest extends AbstractFunctionalTestCase
{
    private const DRAFT_WORKSPACE = 1;
    private const FOREIGN_WORKSPACE = 2;
    private const IN_LIVE = 1797500500;
    private const PAGE_NOT_VISIBLE = 1797500504;
    private const PREVIEW_LINKS_OFF = 1797500508;
    private const PREVIEW_PAGE_NOT_VISIBLE = 1797500516;
    private const LANGUAGE_NOT_ALLOWED = 1797500520;
    private const UNKNOWN_LANGUAGE = 1797500524;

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
    public function getWorkspaceChangesListsNewChangedDeletedAndMovedRecords(int $userUid): void
    {
        $this->loginAs($userUid);
        $this->callTool('switch_workspace', ['workspaceId' => self::DRAFT_WORKSPACE]);
        $this->callTool('update_content_element', ['contentUid' => 1, 'fields' => ['header' => 'Draft header']]);
        $this->callTool('delete_record', ['table' => 'tt_content', 'uid' => 2]);
        $this->callTool('move_record', ['table' => 'pages', 'uid' => 3, 'intoPageUid' => 2]);
        $newUid = $this->callTool(
            'create_content_element',
            ['pageUid' => 2, 'contentType' => 'text', 'fields' => ['header' => 'Draft element']]
        )['contentUid'];

        $result = $this->callTool('get_workspace_changes');

        self::assertSame(self::DRAFT_WORKSPACE, $result['workspaceId']);
        $actions = $this->getActions($result['changes']);
        self::assertSame('changed', $actions['tt_content:1']);
        self::assertSame('deleted', $actions['tt_content:2']);
        self::assertSame('moved', $actions['pages:3']);
        self::assertSame('new', $actions['tt_content:' . $newUid]);
        $changedElement = $this->findChange($result['changes'], 'tt_content', 1);
        self::assertSame('Draft header', $changedElement['title']);
        self::assertSame(2, $changedElement['pageUid']);
        self::assertSame(0, $changedElement['stage']['id']);
        self::assertNotNull($changedElement['changedAt']);
    }

    #[Test]
    public function getWorkspaceChangesRefusesLive(): void
    {
        $this->loginAs(self::EDITOR);

        $this->expectException(ClientFacingException::class);
        $this->expectExceptionCode(self::IN_LIVE);
        $this->callTool('get_workspace_changes');
    }

    #[Test]
    public function getWorkspaceChangesLeavesOutTheChangesOfAnotherWorkspace(): void
    {
        $this->loginAs(self::ADMIN);
        $this->callTool('switch_workspace', ['workspaceId' => self::FOREIGN_WORKSPACE]);
        $this->callTool('update_content_element', ['contentUid' => 1, 'fields' => ['header' => 'Foreign draft']]);

        $this->callTool('switch_workspace', ['workspaceId' => self::DRAFT_WORKSPACE]);
        $result = $this->callTool('get_workspace_changes');

        self::assertSame([], $result['changes']);
    }

    #[Test]
    public function getWorkspaceChangesLeavesOutChangesOutsideOfTheMountOfAnEditor(): void
    {
        $this->changeContentInTheDraftWorkspace(3, 'Draft outside');

        $this->loginAs(self::EDITOR);
        $this->callTool('switch_workspace', ['workspaceId' => self::DRAFT_WORKSPACE]);
        $result = $this->callTool('get_workspace_changes');

        self::assertSame([], $result['changes']);
    }

    #[Test]
    public function getWorkspaceChangesListsChangesOutsideOfEveryMountForAnAdministrator(): void
    {
        $this->changeContentInTheDraftWorkspace(3, 'Draft outside');

        $result = $this->callTool('get_workspace_changes');

        self::assertArrayHasKey('tt_content:3', $this->getActions($result['changes']));
    }

    #[Test]
    public function getWorkspaceChangesLeavesOutADeniedTable(): void
    {
        $this->changeContentInTheDraftWorkspace(1, 'Draft header');
        $this->callTool('update_page', ['pageUid' => 3, 'fields' => ['title' => 'Draft title']]);
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['in2mcp']['deniedTables'] = 'tt_cont*';

        $result = $this->callTool('get_workspace_changes');

        self::assertSame(['pages:3'], array_keys($this->getActions($result['changes'])));
    }

    #[Test]
    public function getWorkspaceChangesOfAPageLeavesOutOtherPages(): void
    {
        $this->changeContentInTheDraftWorkspace(1, 'Draft header');
        $this->callTool('update_page', ['pageUid' => 3, 'fields' => ['title' => 'Draft title']]);

        $result = $this->callTool('get_workspace_changes', ['pageUid' => 2]);

        self::assertSame(['tt_content:1'], array_keys($this->getActions($result['changes'])));
    }

    #[Test]
    public function getWorkspaceChangesRefusesAPageOutsideOfTheMount(): void
    {
        $this->loginAs(self::EDITOR);
        $this->callTool('switch_workspace', ['workspaceId' => self::DRAFT_WORKSPACE]);

        $this->expectException(ClientFacingException::class);
        $this->expectExceptionCode(self::PAGE_NOT_VISIBLE);
        $this->callTool('get_workspace_changes', ['pageUid' => 4]);
    }

    #[Test]
    public function getWorkspaceChangesPagesThroughTheChanges(): void
    {
        $this->changeContentInTheDraftWorkspace(1, 'Draft header');
        $this->callTool('update_content_element', ['contentUid' => 2, 'fields' => ['header' => 'Second draft']]);

        $first = $this->callTool('get_workspace_changes', ['limit' => 1]);
        $second = $this->callTool('get_workspace_changes', ['limit' => 1, 'offset' => $first['nextOffset']]);

        self::assertSame(2, $first['total']);
        self::assertSame(1, $first['nextOffset']);
        self::assertNull($second['nextOffset']);
        self::assertNotSame($first['changes'][0]['uid'], $second['changes'][0]['uid']);
    }

    #[Test]
    public function createPreviewLinkIsOffByDefault(): void
    {
        $this->loginAs(self::EDITOR);
        $this->callTool('switch_workspace', ['workspaceId' => self::DRAFT_WORKSPACE]);

        $this->expectException(ClientFacingException::class);
        $this->expectExceptionCode(self::PREVIEW_LINKS_OFF);
        $this->callTool('create_preview_link', ['pageUid' => 2]);
    }

    public static function previewLinkDataProvider(): array
    {
        return [
            'administrator, translation' => [self::ADMIN, 1, 'https://typo3-testing.local/de/'],
            'editor, default language' => [self::EDITOR, 0, 'https://typo3-testing.local/'],
        ];
    }

    #[Test]
    #[DataProvider('previewLinkDataProvider')]
    public function createPreviewLinkCreatesALinkForTheCurrentWorkspace(
        int $userUid,
        int $languageId,
        string $expectedStart
    ): void {
        $this->activatePreviewLinks();
        $this->loginAs($userUid);
        $this->callTool('switch_workspace', ['workspaceId' => self::DRAFT_WORKSPACE]);

        $result = $this->callTool('create_preview_link', ['pageUid' => 2, 'languageId' => $languageId]);

        self::assertStringStartsWith($expectedStart, $result['url']);
        parse_str((string)parse_url($result['url'], PHP_URL_QUERY), $parameters);
        $preview = $this->findPreview((string)($parameters['ADMCMD_prev'] ?? ''));
        self::assertSame(self::DRAFT_WORKSPACE, json_decode($preview['config'], true)['fullWorkspace']);
        self::assertSame(date(DATE_ATOM, (int)$preview['endtime']), $result['expiresAt']);
        self::assertGreaterThan(time(), (int)$preview['endtime']);
    }

    #[Test]
    public function createPreviewLinkRefusesLive(): void
    {
        $this->activatePreviewLinks();
        $this->loginAs(self::EDITOR);

        $this->expectException(ClientFacingException::class);
        $this->expectExceptionCode(self::IN_LIVE);
        $this->callTool('create_preview_link', ['pageUid' => 2]);
    }

    public static function refusedPreviewDataProvider(): array
    {
        return [
            'page outside of the mount' => [4, 0, self::PREVIEW_PAGE_NOT_VISIBLE],
            'page without read permission' => [5, 0, self::PREVIEW_PAGE_NOT_VISIBLE],
            'language the editor may not use' => [2, 1, self::LANGUAGE_NOT_ALLOWED],
        ];
    }

    #[Test]
    #[DataProvider('refusedPreviewDataProvider')]
    public function createPreviewLinkRefusesWhatTheEditorMayNotSee(int $pageUid, int $languageId, int $code): void
    {
        $this->activatePreviewLinks();
        $this->loginAs(self::EDITOR);
        $this->callTool('switch_workspace', ['workspaceId' => self::DRAFT_WORKSPACE]);

        $this->expectException(ClientFacingException::class);
        $this->expectExceptionCode($code);
        $this->callTool('create_preview_link', ['pageUid' => $pageUid, 'languageId' => $languageId]);
    }

    #[Test]
    public function createPreviewLinkRefusesALanguageOfNoSite(): void
    {
        $this->activatePreviewLinks();
        $this->loginAs(self::ADMIN);
        $this->callTool('switch_workspace', ['workspaceId' => self::DRAFT_WORKSPACE]);

        $this->expectException(ClientFacingException::class);
        $this->expectExceptionCode(self::UNKNOWN_LANGUAGE);
        $this->callTool('create_preview_link', ['pageUid' => 2, 'languageId' => 7]);
    }

    private function changeContentInTheDraftWorkspace(int $contentUid, string $header): void
    {
        $this->loginAs(self::ADMIN);
        $this->callTool('switch_workspace', ['workspaceId' => self::DRAFT_WORKSPACE]);
        $this->callTool('update_content_element', ['contentUid' => $contentUid, 'fields' => ['header' => $header]]);
    }

    private function activatePreviewLinks(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['in2mcp']['previewLinks'] = '1';
    }

    /**
     * @param list<array<string, mixed>> $changes
     * @return array<string, string> Action by "table:uid"
     */
    private function getActions(array $changes): array
    {
        $actions = [];
        foreach ($changes as $change) {
            $actions[$change['table'] . ':' . $change['uid']] = $change['action'];
        }
        return $actions;
    }

    /**
     * @param list<array<string, mixed>> $changes
     * @return array<string, mixed>
     */
    private function findChange(array $changes, string $table, int $uid): array
    {
        $matches = array_filter(
            $changes,
            static fn (array $change): bool => $change['table'] === $table && $change['uid'] === $uid
        );
        self::assertCount(1, $matches);
        return reset($matches);
    }

    /**
     * @return array<string, mixed>
     */
    #[Test]
    #[DataProvider('userDataProvider')]
    public function createPreviewLinkLeavesATraceWithoutTheKeyword(int $userUid): void
    {
        $this->activatePreviewLinks();
        $this->loginAs($userUid);
        $this->callTool('switch_workspace', ['workspaceId' => self::DRAFT_WORKSPACE]);

        $result = $this->callTool('create_preview_link', ['pageUid' => 2]);

        $queryBuilder = $this->getConnectionPool()->getQueryBuilderForTable('sys_log');
        $entries = $queryBuilder
            ->select('*')
            ->from('sys_log')
            ->where($queryBuilder->expr()->eq('tablename', $queryBuilder->createNamedParameter('sys_preview')))
            ->executeQuery()
            ->fetchAllAssociative();
        self::assertCount(1, $entries);
        self::assertSame($userUid, (int)$entries[0]['userid']);
        self::assertSame(2, (int)$entries[0]['event_pid']);
        $data = json_decode($entries[0]['log_data'], true);
        self::assertSame(self::DRAFT_WORKSPACE, $data['workspace']);
        self::assertSame($result['expiresAt'], $data['expiresAt']);
        parse_str((string)parse_url($result['url'], PHP_URL_QUERY), $parameters);
        self::assertStringNotContainsString($parameters['ADMCMD_prev'], json_encode($entries[0]));
    }

    private function findPreview(string $keyword): array
    {
        $queryBuilder = $this->getConnectionPool()->getQueryBuilderForTable('sys_preview');
        $preview = $queryBuilder
            ->select('*')
            ->from('sys_preview')
            ->where($queryBuilder->expr()->eq('keyword', $queryBuilder->createNamedParameter($keyword)))
            ->executeQuery()
            ->fetchAssociative();
        self::assertIsArray($preview, 'There is no preview record for the keyword of the link');
        return $preview;
    }
}
