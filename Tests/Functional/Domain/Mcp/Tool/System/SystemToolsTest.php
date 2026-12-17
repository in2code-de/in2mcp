<?php

declare(strict_types=1);

namespace In2code\In2mcp\Tests\Functional\Domain\Mcp\Tool\System;

use In2code\In2mcp\Exception\ClientFacingException;
use In2code\In2mcp\Tests\Functional\AbstractFunctionalTestCase;
use PHPUnit\Framework\Attributes\Test;

final class SystemToolsTest extends AbstractFunctionalTestCase
{
    private const WORKSPACES_NOT_INSTALLED = 1756802404;

    #[Test]
    public function getBackendUserDescribesTheEditor(): void
    {
        $this->loginAs(self::EDITOR);

        $result = $this->callTool('get_backend_user');

        self::assertSame('editor', $result['username']);
        self::assertFalse($result['isAdmin']);
        self::assertSame([0], $result['allowedLanguages']);
    }

    #[Test]
    public function getBackendUserDescribesTheSystem(): void
    {
        $this->loginAs(self::ADMIN);
        $administrator = $this->callTool('get_backend_user')['system'];
        $this->loginAs(self::EDITOR);
        $editor = $this->callTool('get_backend_user')['system'];

        self::assertSame('Testing', $administrator['applicationContext']);
        self::assertFalse($administrator['isProduction']);
        self::assertSame(['main'], array_column($administrator['sites'], 'identifier'));
        self::assertSame([0, 1], array_column($administrator['sites'][0]['languages'], 'languageId'));
        self::assertSame('strict', $administrator['sites'][0]['languages'][1]['fallbackType']);
        self::assertSame(['main'], array_column($editor['sites'], 'identifier'));
        self::assertSame([0], array_column($editor['sites'][0]['languages'], 'languageId'));
    }

    #[Test]
    public function getBackendUsersListsUsersForAnAdministrator(): void
    {
        $this->loginAs(self::ADMIN);

        $usernames = array_column($this->callTool('get_backend_users'), 'username');

        self::assertContains('editor', $usernames);
        self::assertNotContains('password', array_keys($this->callTool('get_backend_users')[0]));
    }

    #[Test]
    public function getBackendUsersRefusesAnEditor(): void
    {
        $this->loginAs(self::EDITOR);

        $this->expectException(ClientFacingException::class);
        $this->callTool('get_backend_users');
    }

    #[Test]
    public function getRecentChangesNamesTheEditorOfAChange(): void
    {
        $this->loginAs(self::EDITOR);
        $this->callTool('update_content_element', ['contentUid' => 1, 'fields' => ['header' => 'Changed']]);
        $this->loginAs(self::ADMIN);

        $result = $this->callTool('get_recent_changes', ['table' => 'tt_content']);

        self::assertSame('editor', $result[0]['username']);
        self::assertSame(1, $result[0]['recordUid']);
        self::assertContains('header', $result[0]['changedFields']);
    }

    #[Test]
    public function getRecentChangesLeavesOutDeniedTables(): void
    {
        $this->loginAs(self::EDITOR);
        $this->callTool('update_content_element', ['contentUid' => 1, 'fields' => ['header' => 'Changed']]);
        $this->callTool('update_page', ['pageUid' => 2, 'fields' => ['title' => 'Changed']]);
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['in2mcp']['deniedTables'] = 'tt_cont*';
        $this->loginAs(self::ADMIN);

        $tables = array_column($this->callTool('get_recent_changes'), 'table');

        self::assertContains('pages', $tables);
        self::assertNotContains('tt_content', $tables);
    }

    #[Test]
    public function getRecentChangesRefusesADeniedTable(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['in2mcp']['deniedTables'] = 'tt_content';
        $this->loginAs(self::ADMIN);

        $this->expectException(ClientFacingException::class);
        $this->expectExceptionCode(1795509483);
        $this->callTool('get_recent_changes', ['table' => 'tt_content']);
    }

    #[Test]
    public function getRecentChangesRefusesAnEditor(): void
    {
        $this->loginAs(self::EDITOR);

        $this->expectException(ClientFacingException::class);
        $this->callTool('get_recent_changes');
    }

    #[Test]
    public function clearCacheOfAPageInTheMount(): void
    {
        $this->loginAs(self::EDITOR);

        self::assertTrue($this->callTool('clear_cache', ['scope' => '2'])['cleared']);
    }

    #[Test]
    public function clearCacheRefusesAPageOutsideOfTheMount(): void
    {
        $this->loginAs(self::EDITOR);

        $this->expectException(ClientFacingException::class);
        $this->callTool('clear_cache', ['scope' => '4']);
    }

    #[Test]
    public function clearCacheRefusesAllCachesForAnEditor(): void
    {
        $this->loginAs(self::EDITOR);

        $this->expectException(ClientFacingException::class);
        $this->callTool('clear_cache', ['scope' => 'all']);
    }

    #[Test]
    public function clearCacheOfAllCachesForAnAdministrator(): void
    {
        $this->loginAs(self::ADMIN);

        self::assertTrue($this->callTool('clear_cache', ['scope' => 'all'])['cleared']);
    }

    #[Test]
    public function schemaOverviewListsTheContentTypesOfAnEditor(): void
    {
        $this->loginAs(self::EDITOR);

        $result = $this->callTool('get_schema', ['pageUid' => 2]);

        self::assertSame(['header', 'text', 'textmedia'], array_column($result['contentTypes'], 'value'));
    }

    #[Test]
    public function schemaOverviewWithoutPageListsOnlyTheContentTypesOfTheGroups(): void
    {
        $this->loginAs(self::EDITOR);

        $result = $this->callTool('get_schema');

        self::assertNotContains('html', array_column($result['contentTypes'], 'value'));
    }

    #[Test]
    public function schemaOverviewListsEveryContentTypeForAnAdministrator(): void
    {
        $this->loginAs(self::ADMIN);

        $result = $this->callTool('get_schema', ['pageUid' => 2]);

        self::assertContains('html', array_column($result['contentTypes'], 'value'));
    }

    #[Test]
    public function schemaOfATableDescribesItsFields(): void
    {
        $this->loginAs(self::EDITOR);

        $result = $this->callTool('get_schema', ['table' => 'tt_content', 'pageUid' => 2]);

        self::assertSame('tt_content', $result['table']);
        self::assertTrue($result['sortable']);
    }

    #[Test]
    public function schemaOverviewPointsToTheFieldsOfOtherTables(): void
    {
        $this->loginAs(self::EDITOR);

        $result = $this->callTool('get_schema');

        self::assertStringContainsString('"table"', $result['hint']);
    }

    #[Test]
    public function schemaOfATableListsTheAllowedLinkTypesOfALinkField(): void
    {
        $this->loginAs(self::ADMIN);

        $result = $this->callTool('get_schema', ['table' => 'tt_content', 'pageUid' => 2]);

        self::assertSame('link', $result['fields']['header_link']['type']);
        self::assertSame(['*'], $result['fields']['header_link']['allowedLinkTypes']);
        self::assertArrayNotHasKey('allowedLinkTypes', $result['fields']['header']);
    }

    #[Test]
    public function schemaRefusesATableTheEditorMayNotRead(): void
    {
        $this->loginAs(self::EDITOR);

        $this->expectException(ClientFacingException::class);
        $this->callTool('get_schema', ['table' => 'sys_category']);
    }

    #[Test]
    public function schemaRefusesAPageOutsideOfTheMount(): void
    {
        $this->loginAs(self::EDITOR);

        $this->expectException(ClientFacingException::class);
        $this->callTool('get_schema', ['pageUid' => 4]);
    }

    #[Test]
    public function getWorkspacesListsLiveAloneWithoutWorkspaces(): void
    {
        foreach ([self::ADMIN, self::EDITOR] as $user) {
            $this->loginAs($user);

            $result = $this->callTool('get_workspaces');

            self::assertSame(0, $result['currentWorkspace']);
            self::assertSame([0], array_column($result['workspaces'], 'uid'));
            self::assertTrue($result['workspaces'][0]['current']);
        }
    }

    #[Test]
    public function getWorkspaceChangesExplainsThatWorkspacesAreNotInstalled(): void
    {
        foreach ([self::ADMIN, self::EDITOR] as $user) {
            $this->loginAs($user);

            try {
                $this->callTool('get_workspace_changes');
                self::fail('get_workspace_changes answered without EXT:workspaces');
            } catch (ClientFacingException $exception) {
                self::assertSame(self::WORKSPACES_NOT_INSTALLED, $exception->getCode());
            }
        }
    }

    #[Test]
    public function createPreviewLinkExplainsThatWorkspacesAreNotInstalled(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['in2mcp']['previewLinks'] = '1';
        $this->loginAs(self::ADMIN);

        $this->expectException(ClientFacingException::class);
        $this->expectExceptionCode(self::WORKSPACES_NOT_INSTALLED);
        $this->callTool('create_preview_link', ['pageUid' => 2]);
    }

    #[Test]
    public function copyRecordWorksWithoutWorkspaces(): void
    {
        $this->loginAs(self::EDITOR);

        $result = $this->callTool('copy_record', ['table' => 'pages', 'uid' => 2, 'intoPageUid' => 3]);

        self::assertSame(3, (int)$result['record']['pid']);
    }

    #[Test]
    public function switchWorkspaceExplainsThatWorkspacesAreNotInstalled(): void
    {
        $this->loginAs(self::ADMIN);

        $this->expectException(ClientFacingException::class);
        $this->callTool('switch_workspace', ['workspaceId' => 1]);
    }
}
