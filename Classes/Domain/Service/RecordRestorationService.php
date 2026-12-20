<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Service;

use Doctrine\DBAL\Exception;
use In2code\In2mcp\Domain\Repository\DeletedRecordRepository;
use In2code\In2mcp\Domain\Repository\PageRepository;
use In2code\In2mcp\Exception\DataHandlerException;
use In2code\In2mcp\Exception\TableNotAccessibleException;
use In2code\In2mcp\Exception\ToolExecutionException;
use In2code\In2mcp\Exception\UserNotFoundException;
use TYPO3\CMS\Core\Type\Bitmask\Permission;

/**
 * The DataHandler restores a page without the subpages and records that were deleted with it. They are found in
 * the history and restored along, but only those below the page - records of a table MCP never writes stay deleted.
 */
class RecordRestorationService
{
    public function __construct(
        private readonly DeletedRecordRepository $deletedRecordRepository,
        private readonly DataHandlerService $dataHandlerService,
        private readonly TableAccessService $tableAccessService,
        private readonly BackendUserService $backendUserService,
        private readonly WorkspaceService $workspaceService,
    ) {
    }

    /**
     * @return array<string, list<int>> table => uids of every restored record
     * @throws DataHandlerException
     * @throws Exception
     * @throws TableNotAccessibleException
     * @throws ToolExecutionException
     * @throws UserNotFoundException
     */
    public function restore(string $table, int $uid): array
    {
        $this->tableAccessService->assertWritable($table);
        $this->assertLiveWorkspace();
        $record = $this->findDeletedRecord($table, $uid);
        $this->assertPageExists($record['pid']);
        $this->assertReachable($record['pid']);

        $isPage = $table === PageRepository::TABLE_NAME;
        if ($isPage) {
            $this->assertPageRestorable($uid);
        }
        $records = $isPage ? $this->collectPageWithItsRecords($uid) : [$table => [$uid]];
        $this->dataHandlerService->restoreRecords($records);
        $this->assertRestored($table, $uid);

        return $this->removeStillDeleted($records);
    }

    /**
     * @return array<string, list<int>>
     * @throws Exception
     * @throws UserNotFoundException
     */
    private function collectPageWithItsRecords(int $pageUid): array
    {
        $deletedTogether = $this->deletedRecordRepository->findDeletedInTheSameAction(
            PageRepository::TABLE_NAME,
            $pageUid
        );
        $pageUids = $this->getPageTree($pageUid, $deletedTogether[PageRepository::TABLE_NAME]);
        $records = [PageRepository::TABLE_NAME => $pageUids];

        unset($deletedTogether[PageRepository::TABLE_NAME]);
        foreach ($deletedTogether as $table => $uids) {
            $uidsOnPages = $this->tableAccessService->isWritable($table)
                ? $this->filterRecordsOnPages($table, $uids, $pageUids)
                : [];
            if ($uidsOnPages !== []) {
                $records[$table] = $uidsOnPages;
            }
        }
        return $records;
    }

    /**
     * Parents come before their children, so the DataHandler finds the page of every record restored already
     *
     * @param list<int> $deletedPageUids
     * @return list<int>
     * @throws Exception
     */
    private function getPageTree(int $pageUid, array $deletedPageUids): array
    {
        $pages = $this->deletedRecordRepository->findDeletedRecords(PageRepository::TABLE_NAME, $deletedPageUids);
        $treeUids = [$pageUid];
        do {
            $children = array_filter(
                $pages,
                static fn (array $page): bool => in_array($page['uid'], $treeUids, true) === false
                    && (in_array($page['pid'], $treeUids, true)
                        || in_array($page['translationParent'], $treeUids, true))
            );
            $treeUids = [...$treeUids, ...array_keys($children)];
        } while ($children !== []);
        return $treeUids;
    }

    /**
     * @param list<int> $uids
     * @param list<int> $pageUids
     * @return list<int>
     * @throws Exception
     */
    private function filterRecordsOnPages(string $table, array $uids, array $pageUids): array
    {
        $records = array_filter(
            $this->deletedRecordRepository->findDeletedRecords($table, $uids),
            static fn (array $record): bool => in_array($record['pid'], $pageUids, true)
        );
        return array_keys($records);
    }

    /**
     * @param array<string, list<int>> $records
     * @return array<string, list<int>>
     * @throws Exception
     */
    private function removeStillDeleted(array $records): array
    {
        $restored = [];
        foreach ($records as $table => $uids) {
            $stillDeleted = array_keys($this->deletedRecordRepository->findDeletedRecords($table, $uids));
            $restored[$table] = array_values(array_diff($uids, $stillDeleted));
        }
        return array_filter($restored);
    }

    /**
     * @return array{uid: int, pid: int, translationParent: int}
     * @throws Exception
     * @throws ToolExecutionException
     */
    private function findDeletedRecord(string $table, int $uid): array
    {
        return $this->deletedRecordRepository->findDeletedRecord($table, $uid) ?? throw new ToolExecutionException(
            'There is no deleted record "' . $table . ':' . $uid . '" that could be restored. Either the record'
            . ' is not deleted, it never existed, or its table removes records right away. Call "get_record" to'
            . ' check whether it exists.',
            1797500800
        );
    }

    /**
     * @throws ToolExecutionException
     */
    private function assertLiveWorkspace(): void
    {
        if ($this->workspaceService->getWorkspaceId() !== WorkspaceService::LIVE_WORKSPACE) {
            throw new ToolExecutionException(
                'Records are restored in live only. A record deleted in a workspace is still there until the'
                . ' deletion is published - discard that change in the workspace module of the backend instead, or'
                . ' call "switch_workspace" with the live workspace to restore a record deleted in live.',
                1797500801
            );
        }
    }

    /**
     * @throws Exception
     * @throws ToolExecutionException
     */
    private function assertPageExists(int $pageUid): void
    {
        if ($this->deletedRecordRepository->findDeletedRecord(PageRepository::TABLE_NAME, $pageUid) !== null) {
            throw new ToolExecutionException(
                'The record is on the page ' . $pageUid . ', which is deleted as well. Restore that page first with'
                . ' "restore_record" - the records that were deleted together with it come back along with it.',
                1797500804
            );
        }
    }

    /**
     * The page of a deleted record has to exist to restore it, so its mount is checked by the page it is on
     *
     * @throws ToolExecutionException
     * @throws UserNotFoundException
     */
    private function assertReachable(int $pageUid): void
    {
        if ($this->backendUserService->hasFullTreeAccess() === false
            && $this->backendUserService->isInWebMount($pageUid) === false
        ) {
            throw new ToolExecutionException(
                'The deleted record is not on a page inside the page mounts of the backend user',
                1797500802
            );
        }
    }

    /**
     * Restoring is the undo of a deletion, so it needs the permission to delete the page. The DataHandler only
     * checks whether a page may be created on its parent page.
     *
     * @throws Exception
     * @throws ToolExecutionException
     * @throws UserNotFoundException
     */
    private function assertPageRestorable(int $pageUid): void
    {
        $page = $this->deletedRecordRepository->findDeletedPagePermissions($pageUid) ?? [];
        if ($this->backendUserService->hasPermissionOnDeletedPage($page, Permission::PAGE_DELETE) === false) {
            throw new ToolExecutionException(
                'The backend user is not allowed to delete the page ' . $pageUid . ' and may therefore not restore'
                . ' it either',
                1797500805
            );
        }
    }

    /**
     * @throws Exception
     * @throws ToolExecutionException
     */
    private function assertRestored(string $table, int $uid): void
    {
        if ($this->deletedRecordRepository->findDeletedRecord($table, $uid) !== null) {
            throw new ToolExecutionException(
                'TYPO3 did not restore "' . $table . ':' . $uid . '" and reported no reason. A record of a'
                . ' workspace version can not be restored this way, restore it in the recycler of the backend.',
                1797500803
            );
        }
    }
}
