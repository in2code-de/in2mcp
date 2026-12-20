<?php

declare(strict_types=1);

namespace In2code\In2mcp\Tests\Functional\Domain\Mcp\Tool\Workspace;

use In2code\In2mcp\Exception\ClientFacingException;
use In2code\In2mcp\Tests\Functional\AbstractFunctionalTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

final class WorkspaceReviewToolsTest extends AbstractFunctionalTestCase
{
    private const DRAFT_WORKSPACE = 1;
    private const STAGE_EDIT = 0;
    private const STAGE_READY_TO_PUBLISH = -10;
    private const IN_LIVE = 1797500500;
    private const NO_CHANGE = 1797500900;
    private const DIFFERENT_STAGES = 1797500901;
    private const NO_SUCH_STAGE = 1797500902;
    private const PUBLISH_IS_NEXT = 1797500903;
    private const INVALID_RECORDS = 1797500906;
    private const PUBLISH_ONLY_IN_PUBLISH_STAGE = 1;
    private const PUBLISH_ONLY_FOR_OWNERS = 2;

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
    public function sendToStageMovesAChangeToReadyToPublish(int $userUid): void
    {
        $this->loginInDraft($userUid);
        $this->changeHeader(1, 'Draft header');

        $result = $this->callTool('send_to_stage', ['records' => [['table' => 'tt_content', 'uid' => 1]]]);

        self::assertSame(self::STAGE_READY_TO_PUBLISH, $result['stage']['id']);
        self::assertSame(self::STAGE_READY_TO_PUBLISH, $this->getStageOfChange('tt_content', 1));
    }

    #[Test]
    public function sendToStageSendsAChangeBack(): void
    {
        $this->loginInDraft(self::ADMIN);
        $this->changeHeader(1, 'Draft header');
        $records = [['table' => 'tt_content', 'uid' => 1]];
        $this->callTool('send_to_stage', ['records' => $records]);

        $result = $this->callTool('send_to_stage', ['records' => $records, 'direction' => 'previous']);

        self::assertSame(self::STAGE_EDIT, $result['stage']['id']);
        self::assertSame(self::STAGE_EDIT, $this->getStageOfChange('tt_content', 1));
    }

    #[Test]
    public function sendToStageRefusesAMemberLeavingReadyToPublish(): void
    {
        $this->loginInDraft(self::EDITOR);
        $this->changeHeader(1, 'Draft header');
        $records = [['table' => 'tt_content', 'uid' => 1]];
        $this->callTool('send_to_stage', ['records' => $records]);

        $this->expectException(ClientFacingException::class);
        $this->callTool('send_to_stage', ['records' => $records, 'direction' => 'previous']);
    }

    #[Test]
    public function sendToStageFollowsTheCustomStagesOfTheWorkspace(): void
    {
        $customStageUid = $this->createCustomStage();
        $this->loginInDraft(self::ADMIN);
        $this->changeHeader(1, 'Draft header');

        $result = $this->callTool('send_to_stage', ['records' => [['table' => 'tt_content', 'uid' => 1]]]);

        self::assertSame($customStageUid, $result['stage']['id']);
        self::assertSame('Review', $result['stage']['title']);
    }

    #[Test]
    public function sendToStageRefusesAMemberLeavingACustomStageWithoutResponsibility(): void
    {
        $customStageUid = $this->createCustomStage();
        $this->loginInDraft(self::EDITOR);
        $this->changeHeader(1, 'Draft header');
        $records = [['table' => 'tt_content', 'uid' => 1]];
        $this->callTool('send_to_stage', ['records' => $records]);
        self::assertSame($customStageUid, $this->getStageOfChange('tt_content', 1));

        try {
            $this->callTool('send_to_stage', ['records' => $records]);
            self::fail('A member who is not responsible for the custom stage must not send the change on');
        } catch (ClientFacingException) {
            self::assertSame($customStageUid, $this->getStageOfChange('tt_content', 1));
        }
    }

    public static function responsiblePersonsDataProvider(): array
    {
        return [
            'responsible user' => ['be_users_' . self::EDITOR],
            'responsible group' => ['be_groups_1'],
        ];
    }

    #[Test]
    #[DataProvider('responsiblePersonsDataProvider')]
    public function sendToStageLetsAResponsibleMemberLeaveACustomStage(string $responsiblePersons): void
    {
        $this->createCustomStage($responsiblePersons);
        $this->loginInDraft(self::EDITOR);
        $this->changeHeader(1, 'Draft header');
        $records = [['table' => 'tt_content', 'uid' => 1]];
        $this->callTool('send_to_stage', ['records' => $records]);

        $result = $this->callTool('send_to_stage', ['records' => $records]);

        self::assertSame(self::STAGE_READY_TO_PUBLISH, $result['stage']['id']);
        self::assertSame(self::STAGE_READY_TO_PUBLISH, $this->getStageOfChange('tt_content', 1));
    }

    #[Test]
    public function sendToStageSendsANewRecord(): void
    {
        $this->loginInDraft(self::EDITOR);
        $newUid = $this->createElement();

        $this->callTool('send_to_stage', ['records' => [['table' => 'tt_content', 'uid' => $newUid]]]);

        self::assertSame(self::STAGE_READY_TO_PUBLISH, $this->getStageOfChange('tt_content', $newUid));
    }

    #[Test]
    public function sendToStageRefusesPublishing(): void
    {
        $this->loginInDraft(self::ADMIN);
        $this->changeHeader(1, 'Draft header');
        $records = [['table' => 'tt_content', 'uid' => 1]];
        $this->callTool('send_to_stage', ['records' => $records]);

        $this->expectException(ClientFacingException::class);
        $this->expectExceptionCode(self::PUBLISH_IS_NEXT);
        $this->callTool('send_to_stage', ['records' => $records]);
    }

    #[Test]
    public function sendToStageRefusesAPreviousStageOfEditing(): void
    {
        $this->loginInDraft(self::EDITOR);
        $this->changeHeader(1, 'Draft header');

        $this->expectException(ClientFacingException::class);
        $this->expectExceptionCode(self::NO_SUCH_STAGE);
        $this->callTool(
            'send_to_stage',
            ['records' => [['table' => 'tt_content', 'uid' => 1]], 'direction' => 'previous']
        );
    }

    #[Test]
    public function sendToStageRefusesChangesInDifferentStages(): void
    {
        $this->loginInDraft(self::ADMIN);
        $this->changeHeader(1, 'Draft header');
        $this->changeHeader(2, 'Second draft header');
        $this->callTool('send_to_stage', ['records' => [['table' => 'tt_content', 'uid' => 1]]]);

        $this->expectException(ClientFacingException::class);
        $this->expectExceptionCode(self::DIFFERENT_STAGES);
        $this->callTool(
            'send_to_stage',
            ['records' => [['table' => 'tt_content', 'uid' => 1], ['table' => 'tt_content', 'uid' => 2]]]
        );
    }

    #[Test]
    public function sendToStageRefusesARecordWithoutChange(): void
    {
        $this->loginInDraft(self::EDITOR);

        $this->expectException(ClientFacingException::class);
        $this->expectExceptionCode(self::NO_CHANGE);
        $this->callTool('send_to_stage', ['records' => [['table' => 'tt_content', 'uid' => 2]]]);
    }

    #[Test]
    public function sendToStageRefusesAnInvalidList(): void
    {
        $this->loginInDraft(self::EDITOR);

        $this->expectException(ClientFacingException::class);
        $this->expectExceptionCode(self::INVALID_RECORDS);
        $this->callTool('send_to_stage', ['records' => [['table' => 'tt_content']]]);
    }

    #[Test]
    public function sendToStageRefusesLive(): void
    {
        $this->loginAs(self::EDITOR);

        $this->expectException(ClientFacingException::class);
        $this->expectExceptionCode(self::IN_LIVE);
        $this->callTool('send_to_stage', ['records' => [['table' => 'tt_content', 'uid' => 1]]]);
    }

    #[Test]
    #[DataProvider('userDataProvider')]
    public function publishWorkspaceChangesPublishesAChangeAndANewRecord(int $userUid): void
    {
        $this->loginInDraft($userUid);
        $this->changeHeader(1, 'Published header');
        $newUid = $this->createElement();

        $result = $this->callTool(
            'publish_workspace_changes',
            ['records' => [['table' => 'tt_content', 'uid' => 1], ['table' => 'tt_content', 'uid' => $newUid]]]
        );

        self::assertTrue($result['published']);
        self::assertSame(0, $this->callTool('get_workspace_changes')['total']);
        $this->callTool('switch_workspace', ['workspaceId' => 0]);
        $page = $this->callTool('get_page', ['pageUid' => 2]);
        $headers = array_column($page['content']['colPos_0'], 'header');
        self::assertContains('Published header', $headers);
        self::assertContains('Draft element', $headers);
    }

    #[Test]
    public function publishWorkspaceChangesPublishesADeletion(): void
    {
        $this->loginInDraft(self::EDITOR);
        $this->callTool('delete_record', ['table' => 'tt_content', 'uid' => 2]);

        $this->callTool('publish_workspace_changes', ['records' => [['table' => 'tt_content', 'uid' => 2]]]);

        $this->callTool('switch_workspace', ['workspaceId' => 0]);
        $this->expectException(ClientFacingException::class);
        $this->callTool('get_record', ['table' => 'tt_content', 'uid' => 2]);
    }

    #[Test]
    public function publishWorkspaceChangesRefusesAMemberWhenOnlyOwnersPublish(): void
    {
        $this->setPublishAccess(self::PUBLISH_ONLY_FOR_OWNERS);
        $this->loginInDraft(self::EDITOR);
        $this->changeHeader(1, 'Draft header');

        $this->expectException(ClientFacingException::class);
        $this->callTool('publish_workspace_changes', ['records' => [['table' => 'tt_content', 'uid' => 1]]]);
    }

    #[Test]
    public function publishWorkspaceChangesRefusesAChangeOutsideOfThePublishStage(): void
    {
        $this->setPublishAccess(self::PUBLISH_ONLY_IN_PUBLISH_STAGE);
        $this->loginInDraft(self::ADMIN);
        $this->changeHeader(1, 'Draft header');

        $this->expectException(ClientFacingException::class);
        $this->callTool('publish_workspace_changes', ['records' => [['table' => 'tt_content', 'uid' => 1]]]);
    }

    #[Test]
    public function publishWorkspaceChangesPublishesFromThePublishStage(): void
    {
        $this->setPublishAccess(self::PUBLISH_ONLY_IN_PUBLISH_STAGE);
        $this->loginInDraft(self::ADMIN);
        $this->changeHeader(1, 'Published header');
        $records = [['table' => 'tt_content', 'uid' => 1]];
        $this->callTool('send_to_stage', ['records' => $records]);

        $this->callTool('publish_workspace_changes', ['records' => $records]);

        self::assertSame(0, $this->callTool('get_workspace_changes')['total']);
    }

    #[Test]
    public function publishWorkspaceChangesRefusesARecordWithoutChange(): void
    {
        $this->loginInDraft(self::ADMIN);

        $this->expectException(ClientFacingException::class);
        $this->expectExceptionCode(self::NO_CHANGE);
        $this->callTool('publish_workspace_changes', ['records' => [['table' => 'tt_content', 'uid' => 1]]]);
    }

    private function loginInDraft(int $userUid): void
    {
        $this->loginAs($userUid);
        $this->callTool('switch_workspace', ['workspaceId' => self::DRAFT_WORKSPACE]);
    }

    private function changeHeader(int $contentUid, string $header): void
    {
        $this->callTool('update_content_element', ['contentUid' => $contentUid, 'fields' => ['header' => $header]]);
    }

    private function createElement(): int
    {
        $result = $this->callTool(
            'create_content_element',
            ['pageUid' => 2, 'contentType' => 'text', 'fields' => ['header' => 'Draft element']]
        );
        return (int)$result['contentUid'];
    }

    private function getStageOfChange(string $table, int $uid): int
    {
        $changes = array_filter(
            $this->callTool('get_workspace_changes')['changes'],
            static fn (array $change): bool => $change['table'] === $table && $change['uid'] === $uid
        );
        self::assertCount(1, $changes);
        return reset($changes)['stage']['id'];
    }

    // Like the backend: the workspace counts its custom stages, the stage lists the people responsible for it
    private function createCustomStage(string $responsiblePersons = ''): int
    {
        $connection = $this->getConnectionPool()->getConnectionForTable('sys_workspace_stage');
        $stage = [
            'pid' => 0,
            'parentid' => self::DRAFT_WORKSPACE,
            'title' => 'Review',
            'responsible_persons' => $responsiblePersons,
        ];
        $connection->insert('sys_workspace_stage', $stage);
        $stageUid = (int)$connection->lastInsertId();
        $this->getConnectionPool()->getConnectionForTable('sys_workspace')
            ->update('sys_workspace', ['custom_stages' => 1], ['uid' => self::DRAFT_WORKSPACE]);
        return $stageUid;
    }

    private function setPublishAccess(int $publishAccess): void
    {
        $this->getConnectionPool()->getConnectionForTable('sys_workspace')
            ->update('sys_workspace', ['publish_access' => $publishAccess], ['uid' => self::DRAFT_WORKSPACE]);
    }
}
