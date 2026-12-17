<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Service;

use Doctrine\DBAL\Exception;
use In2code\In2mcp\Domain\Repository\PageRepository;
use In2code\In2mcp\Domain\Repository\WorkspaceVersionRepository;
use In2code\In2mcp\Exception\ToolExecutionException;
use In2code\In2mcp\Exception\UserNotFoundException;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Core\Versioning\VersionState;
use TYPO3\CMS\Workspaces\Service\StagesService;
use TYPO3\CMS\Workspaces\Service\WorkspaceService as CoreWorkspaceService;

/**
 * The changes of the current workspace, collected by the core exactly as for the workspaces module: page mounts,
 * page permissions, languages and tables_select of the user apply. Denied tables are left out on top.
 */
class WorkspaceChangeService
{
    // The workspaces module uses this depth for "infinite"
    private const MAXIMUM_DEPTH = 999;
    private const ALL_STAGES = -99;
    private const EVERY_PAGE = -1;
    private const SELECTION_TYPE = 'tables_select';
    private const VERSION_STATE_FIELD = 't3ver_state';
    private const LIVE_UID_FIELD = 't3ver_oid';
    private const STAGE_FIELD = 't3ver_stage';

    public function __construct(
        private readonly WorkspaceService $workspaceService,
        private readonly TableAccessService $tableAccessService,
        private readonly TcaService $tcaService,
        private readonly PageRepository $pageRepository,
        private readonly WorkspaceVersionRepository $workspaceVersionRepository,
        private readonly ?CoreWorkspaceService $coreWorkspaceService = null,
        private readonly ?StagesService $stagesService = null,
    ) {
    }

    /**
     * @return list<array<string, mixed>> Newest change first
     * @throws Exception
     * @throws ToolExecutionException
     * @throws UserNotFoundException
     */
    public function findChanges(int $pageUid): array
    {
        $this->workspaceService->assertInWorkspace();
        if ($pageUid > 0 && $this->pageRepository->findByUid($pageUid) === null) {
            throw new ToolExecutionException(
                'The page ' . $pageUid . ' does not exist or the backend user may not see it',
                1797500504
            );
        }

        $versions = $this->coreWorkspaceService?->selectVersionsInWorkspace(
            $this->workspaceService->getWorkspaceId(),
            self::ALL_STAGES,
            $pageUid > 0 ? $pageUid : self::EVERY_PAGE,
            self::MAXIMUM_DEPTH,
            self::SELECTION_TYPE
        ) ?? [];

        $changes = [];
        foreach ($versions as $table => $versionsOfTable) {
            if ($this->tableAccessService->isReadable((string)$table)) {
                $changes = [...$changes, ...$this->describeChanges((string)$table, $versionsOfTable)];
            }
        }

        usort(
            $changes,
            static fn (array $first, array $second): int => [$second['changedAt'], $first['table'], $first['uid']]
                <=> [$first['changedAt'], $second['table'], $second['uid']]
        );
        return $changes;
    }

    /**
     * @param list<array<string, mixed>> $versions
     * @return list<array<string, mixed>>
     * @throws Exception
     */
    private function describeChanges(string $table, array $versions): array
    {
        $rows = $this->workspaceVersionRepository->findByUids(
            $table,
            array_map(static fn (array $version): int => (int)$version['uid'], $versions)
        );

        $changes = [];
        foreach ($versions as $version) {
            $row = $rows[(int)$version['uid']] ?? null;
            if ($row !== null) {
                $changes[] = $this->describeChange($table, $version, $row);
            }
        }
        return $changes;
    }

    /**
     * @param array<string, mixed> $version Entry of the core, its "t3ver_oid" is the uid every other tool uses
     * @param array<string, mixed> $row The version row itself
     * @return array<string, mixed>
     */
    private function describeChange(string $table, array $version, array $row): array
    {
        $stage = (int)($row[self::STAGE_FIELD] ?? 0);
        $updatedAtField = $this->tcaService->getUpdatedAtField($table);
        $changedAt = $updatedAtField === null ? 0 : (int)($row[$updatedAtField] ?? 0);

        $change = [
            'table' => $table,
            'uid' => (int)($version[self::LIVE_UID_FIELD] ?? $row['uid']),
            'pageUid' => $table === PageRepository::TABLE_NAME
                ? (int)($version[self::LIVE_UID_FIELD] ?? $row['uid'])
                : (int)$row['pid'],
            'action' => $this->getAction($row),
            'title' => BackendUtility::getRecordTitle($table, $row),
            'stage' => ['id' => $stage, 'title' => $this->stagesService?->getStageTitle($stage) ?? ''],
            'changedAt' => $changedAt > 0 ? date(DATE_ATOM, $changedAt) : null,
        ];

        $languageField = $this->tcaService->getLanguageField($table);
        if ($languageField !== null) {
            $change['languageId'] = (int)($row[$languageField] ?? 0);
        }
        return $change;
    }

    /**
     * @param array<string, mixed> $row
     */
    private function getAction(array $row): string
    {
        return match (VersionState::tryFrom((int)($row[self::VERSION_STATE_FIELD] ?? 0))) {
            VersionState::NEW_PLACEHOLDER => 'new',
            VersionState::DELETE_PLACEHOLDER => 'deleted',
            VersionState::MOVE_POINTER => 'moved',
            default => 'changed',
        };
    }
}
