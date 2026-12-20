<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Service;

use Doctrine\DBAL\Exception;
use In2code\In2mcp\Domain\Repository\WorkspaceStageRepository;
use In2code\In2mcp\Domain\Repository\WorkspaceVersionRepository;
use In2code\In2mcp\Exception\DataHandlerException;
use In2code\In2mcp\Exception\TableNotAccessibleException;
use In2code\In2mcp\Exception\ToolExecutionException;
use In2code\In2mcp\Exception\UserNotFoundException;
use TYPO3\CMS\Workspaces\Service\StagesService;

/**
 * Sends the changes of the current workspace through its stages and publishes them, like the buttons of the
 * workspaces module. Who may do that is decided by EXT:workspaces, this service only finds the versions and the
 * stage before or after the current one - the same order for TYPO3 13 and 14, whose stage api differs.
 */
class WorkspaceReviewService
{
    public const DIRECTION_NEXT = 'next';
    public const DIRECTION_PREVIOUS = 'previous';

    // The values of StagesService, which only exists with EXT:workspaces
    private const STAGE_EDIT = 0;
    private const STAGE_READY_TO_PUBLISH = -10;
    private const STAGE_PUBLISH = -20;
    private const WORKSPACE_FIELD = 't3ver_wsid';
    private const STAGE_FIELD = 't3ver_stage';

    public function __construct(
        private readonly WorkspaceService $workspaceService,
        private readonly TableAccessService $tableAccessService,
        private readonly WorkspaceVersionRepository $workspaceVersionRepository,
        private readonly WorkspaceStageRepository $workspaceStageRepository,
        private readonly DataHandlerService $dataHandlerService,
        private readonly ?StagesService $stagesService = null,
    ) {
    }

    /**
     * @param list<array{table: string, uid: int}> $records
     * @return array{id: int, title: string} the new stage
     * @throws DataHandlerException
     * @throws Exception
     * @throws TableNotAccessibleException
     * @throws ToolExecutionException
     * @throws UserNotFoundException
     */
    public function sendToStage(array $records, string $direction, string $comment): array
    {
        $this->workspaceService->assertInWorkspace();
        $versions = $this->findVersions($records);
        $targetStage = $this->getTargetStage($this->getCommonStage($versions), $direction);

        $this->dataHandlerService->setStage($versions, $targetStage, $comment);
        foreach ($versions as $version) {
            $this->assertStage($version, $targetStage);
        }
        return $this->describeStage($targetStage);
    }

    /**
     * @param list<array{table: string, uid: int}> $records
     * @throws DataHandlerException
     * @throws Exception
     * @throws TableNotAccessibleException
     * @throws ToolExecutionException
     * @throws UserNotFoundException
     */
    public function publish(array $records): void
    {
        $this->workspaceService->assertInWorkspace();
        $versions = $this->findVersions($records);

        $this->dataHandlerService->publishVersions($versions);
        foreach ($versions as $version) {
            $this->assertPublished($version);
        }
    }

    /**
     * @param list<array{table: string, uid: int}> $records
     * @return list<array{table: string, liveUid: int, versionUid: int, stage: int}>
     * @throws Exception
     * @throws TableNotAccessibleException
     * @throws ToolExecutionException
     * @throws UserNotFoundException
     */
    private function findVersions(array $records): array
    {
        return array_map(fn (array $record): array => $this->findVersion($record['table'], $record['uid']), $records);
    }

    /**
     * A new record is its own version, a changed, moved or deleted one has a version that points to it
     *
     * @return array{table: string, liveUid: int, versionUid: int, stage: int}
     * @throws Exception
     * @throws TableNotAccessibleException
     * @throws ToolExecutionException
     * @throws UserNotFoundException
     */
    private function findVersion(string $table, int $uid): array
    {
        $this->tableAccessService->assertWritable($table);
        $versionUid = $this->workspaceService->getVersionUid($table, $uid);
        $row = $this->workspaceVersionRepository->findByUids($table, [$versionUid])[$versionUid] ?? [];

        if ((int)($row[self::WORKSPACE_FIELD] ?? 0) !== $this->workspaceService->getWorkspaceId()) {
            throw new ToolExecutionException(
                'The record "' . $table . ':' . $uid . '" has no unpublished change in the current workspace.'
                . ' Call "get_workspace_changes" for the changes and their uids.',
                1797500900
            );
        }
        return [
            'table' => $table,
            'liveUid' => $uid,
            'versionUid' => $versionUid,
            'stage' => (int)($row[self::STAGE_FIELD] ?? self::STAGE_EDIT),
        ];
    }

    /**
     * @param list<array{table: string, liveUid: int, versionUid: int, stage: int}> $versions
     * @throws ToolExecutionException
     */
    private function getCommonStage(array $versions): int
    {
        $stages = array_values(array_unique(array_column($versions, 'stage')));
        if (count($stages) !== 1) {
            throw new ToolExecutionException(
                'The changes are in different stages (' . implode(', ', $stages) . '). Send the changes of each'
                . ' stage in a call of their own.',
                1797500901
            );
        }
        return $stages[0];
    }

    /**
     * @throws Exception
     * @throws ToolExecutionException
     */
    private function getTargetStage(int $currentStage, string $direction): int
    {
        $stages = $this->getStageOrder();
        $position = array_search($currentStage, $stages, true);
        $step = $direction === self::DIRECTION_PREVIOUS ? -1 : 1;
        $targetStage = $position === false ? null : ($stages[$position + $step] ?? null);

        if ($targetStage === null) {
            throw new ToolExecutionException(
                'There is no ' . $direction . ' stage after "' . $this->describeStage($currentStage)['title']
                . '" in this workspace',
                1797500902
            );
        }
        if ($targetStage === self::STAGE_PUBLISH) {
            throw new ToolExecutionException(
                'The next step after "' . $this->describeStage($currentStage)['title'] . '" is publishing. Call'
                . ' "publish_workspace_changes" to publish the changes.',
                1797500903
            );
        }
        return $targetStage;
    }

    /**
     * @return list<int>
     * @throws Exception
     */
    private function getStageOrder(): array
    {
        return [
            self::STAGE_EDIT,
            ...$this->workspaceStageRepository->findCustomStageUids($this->workspaceService->getWorkspaceId()),
            self::STAGE_READY_TO_PUBLISH,
            self::STAGE_PUBLISH,
        ];
    }

    /**
     * @return array{id: int, title: string}
     */
    private function describeStage(int $stage): array
    {
        return ['id' => $stage, 'title' => $this->stagesService?->getStageTitle($stage) ?? ''];
    }

    /**
     * @param array{table: string, liveUid: int, versionUid: int, stage: int} $version
     * @throws Exception
     * @throws ToolExecutionException
     */
    private function assertStage(array $version, int $stage): void
    {
        $row = $this->findVersionRow($version);
        if ((int)($row[self::STAGE_FIELD] ?? self::STAGE_EDIT) !== $stage) {
            throw new ToolExecutionException(
                'TYPO3 did not move "' . $version['table'] . ':' . $version['liveUid'] . '" to the stage ' . $stage
                . ' and reported no reason',
                1797500904
            );
        }
    }

    /**
     * A published version is removed, a published new record stays with the live workspace
     *
     * @param array{table: string, liveUid: int, versionUid: int, stage: int} $version
     * @throws Exception
     * @throws ToolExecutionException
     */
    private function assertPublished(array $version): void
    {
        $row = $this->findVersionRow($version);
        if ($row !== [] && (int)($row[self::WORKSPACE_FIELD] ?? 0) !== WorkspaceService::LIVE_WORKSPACE) {
            throw new ToolExecutionException(
                'TYPO3 did not publish "' . $version['table'] . ':' . $version['liveUid'] . '" and reported no'
                . ' reason',
                1797500905
            );
        }
    }

    /**
     * @param array{table: string, liveUid: int, versionUid: int, stage: int} $version
     * @return array<string, mixed>
     * @throws Exception
     */
    private function findVersionRow(array $version): array
    {
        $versionUid = $version['versionUid'];
        return $this->workspaceVersionRepository->findByUids($version['table'], [$versionUid])[$versionUid] ?? [];
    }
}
