<?php

declare(strict_types=1);

namespace In2code\In2mcp\Tests\Unit\Domain\Service;

use In2code\In2mcp\Domain\Repository\WorkspaceRepository;
use In2code\In2mcp\Domain\Service\BackendUserService;
use In2code\In2mcp\Domain\Service\WorkspaceService;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\WorkspaceAspect;
use TYPO3\CMS\Core\Package\PackageManager;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class WorkspaceServiceTest extends UnitTestCase
{
    #[Test]
    public function getWorkspaceIdReadsTheWorkspaceAspect(): void
    {
        self::assertSame(3, $this->createSubject(3)->getWorkspaceId());
    }

    #[Test]
    public function getWorkspaceIdIsLiveWithoutAspect(): void
    {
        self::assertSame(WorkspaceService::LIVE_WORKSPACE, $this->createSubject(null)->getWorkspaceId());
    }

    #[Test]
    public function overlayRecordReturnsTheRecordUnchangedInLive(): void
    {
        $record = ['uid' => 20, 'pid' => 9, 'header' => 'Live'];

        self::assertSame($record, $this->createSubject(0)->overlayRecord('tt_content', $record));
    }

    #[Test]
    public function overlayRecordsKeepsEveryRecordInLive(): void
    {
        $records = [5 => ['uid' => 20], 9 => ['uid' => 21]];

        self::assertSame(
            [['uid' => 20], ['uid' => 21]],
            $this->createSubject(0)->overlayRecords('tt_content', $records)
        );
    }

    #[Test]
    public function workspacesListLiveAloneWithoutTheExtension(): void
    {
        $workspaces = $this->createSubject(0)->findAccessibleWorkspaces();

        self::assertSame([0], array_column($workspaces, 'uid'));
        self::assertTrue($workspaces[0]['current']);
    }

    #[Test]
    public function workspaceCanNotBeSwitchedWithoutTheExtension(): void
    {
        $this->expectExceptionCode(1756802404);
        $this->createSubject(0)->switchWorkspace(1);
    }

    #[Test]
    public function assertInWorkspaceExplainsThatTheExtensionIsMissing(): void
    {
        $this->expectExceptionCode(1756802404);
        $this->createSubject(1)->assertInWorkspace();
    }

    #[Test]
    public function assertInWorkspaceRefusesLive(): void
    {
        $this->expectExceptionCode(1797500500);
        $this->createSubject(0, true)->assertInWorkspace();
    }

    #[Test]
    public function assertInWorkspaceAcceptsAWorkspace(): void
    {
        $this->expectNotToPerformAssertions();
        $this->createSubject(1, true)->assertInWorkspace();
    }

    private function createSubject(?int $workspaceId, bool $isWorkspacesInstalled = false): WorkspaceService
    {
        $context = new Context();
        if ($workspaceId !== null) {
            $context->setAspect('workspace', new WorkspaceAspect($workspaceId));
        }
        $packageManager = self::createStub(PackageManager::class);
        $packageManager->method('isPackageActive')->willReturn($isWorkspacesInstalled);

        return new WorkspaceService(
            $context,
            $packageManager,
            self::createStub(WorkspaceRepository::class),
            self::createStub(BackendUserService::class)
        );
    }
}
