<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Service;

use Doctrine\DBAL\Exception;
use In2code\In2mcp\Domain\Model\RecordPosition;
use In2code\In2mcp\Domain\Repository\ContentRepository;
use In2code\In2mcp\Domain\Repository\RecordRepository;
use In2code\In2mcp\Exception\ToolExecutionException;

/**
 * Turns a position into the target of a DataHandler command: a positive target is the beginning of a page, a
 * negative one the record to follow. Appending at the end of a page therefore means following its last record.
 */
class RecordPositionService
{
    public function __construct(
        private readonly ContentRepository $contentRepository,
        private readonly RecordRepository $recordRepository,
    ) {
    }

    /**
     * @throws Exception
     * @throws ToolExecutionException
     */
    public function getMoveTarget(string $table, int $uid, RecordPosition $position): int
    {
        // A moved record is no anchor for itself: if it already is the last one, it stays behind the one before it
        return $this->getTarget($table, $uid, $position, $uid);
    }

    /**
     * @throws Exception
     * @throws ToolExecutionException
     */
    public function getCopyTarget(string $table, int $uid, RecordPosition $position): int
    {
        return $this->getTarget($table, $uid, $position, 0);
    }

    /**
     * Fields that travel with the move or copy. The column and the container are ordinary fields, so a command
     * that does not carry them leaves the element in its old column - which looks like a command that did not work.
     *
     * @return array<string, int>
     * @throws ToolExecutionException
     */
    public function getUpdate(string $table, RecordPosition $position): array
    {
        if ($position->isChangingTheColumn() === false) {
            return [];
        }

        if ($table !== ContentRepository::TABLE_NAME) {
            throw new ToolExecutionException(
                '"colPos" and "containerParentUid" only exist for content elements, not for "' . $table . '"',
                1756801048
            );
        }

        if ($position->getColPos() < 0) {
            throw new ToolExecutionException(
                '"containerParentUid" needs "colPos" as well, because a position inside a container is the'
                . ' combination of both',
                1756801052
            );
        }

        $update = ['colPos' => $position->getColPos()];
        $containerParentUid = $position->getContainerParentUid();
        if ($containerParentUid >= 0) {
            if ($containerParentUid > 0 && $this->contentRepository->isContainerInstalled() === false) {
                throw new ToolExecutionException(
                    'This installation has no container elements, so "containerParentUid" cannot be used',
                    1756801056
                );
            }
            if ($this->contentRepository->isContainerInstalled()) {
                $update[ContentRepository::CONTAINER_PARENT_FIELD] = $containerParentUid;
            }
        }

        return $update;
    }

    /**
     * @throws Exception
     * @throws ToolExecutionException
     */
    private function getTarget(string $table, int $uid, RecordPosition $position, int $excludedUid): int
    {
        $this->assertExactlyOneTarget($position);
        $anchorUid = $position->isBehindRecord()
            ? 0
            : $this->findAppendAnchorUid($table, $uid, $position, $excludedUid);

        return match (true) {
            $position->isBehindRecord() => -$position->getAfterRecordUid(),
            $anchorUid > 0 => -$anchorUid,
            default => $position->getIntoPageUid(),
        };
    }

    /**
     * @throws ToolExecutionException
     */
    private function assertExactlyOneTarget(RecordPosition $position): void
    {
        if ($position->hasExactlyOneTarget() === false) {
            throw new ToolExecutionException(
                'Exactly one of "intoPageUid" and "afterRecordUid" must be given',
                1756800900
            );
        }
    }

    /**
     * Uid of the last record at the end of the target, 0 for the start of the page or an empty page
     *
     * @throws Exception
     * @throws ToolExecutionException
     */
    private function findAppendAnchorUid(string $table, int $uid, RecordPosition $position, int $excludedUid): int
    {
        $anchorUid = 0;
        if ($position->isAtStart() === false && $table !== ContentRepository::TABLE_NAME) {
            $anchorUid = $this->recordRepository->findLastUidOnPid($table, $position->getIntoPageUid(), $excludedUid);
        }
        if ($position->isAtStart() === false && $table === ContentRepository::TABLE_NAME) {
            $anchorUid = $this->findLastContentUid($uid, $position, $excludedUid);
        }
        return $anchorUid;
    }

    /**
     * The column and the container of the element decide where "the end" is. They are taken from the position
     * when it changes them, and from the element otherwise.
     *
     * @throws Exception
     * @throws ToolExecutionException
     */
    private function findLastContentUid(int $uid, RecordPosition $position, int $excludedUid): int
    {
        $record = $this->contentRepository->findByUid($uid);
        if ($record === null) {
            throw new ToolExecutionException('There is no content element with uid ' . $uid, 1756801400);
        }

        $update = $this->getUpdate(ContentRepository::TABLE_NAME, $position);
        $colPos = $update['colPos'] ?? (int)($record['colPos'] ?? 0);
        $containerParentUid = $update[ContentRepository::CONTAINER_PARENT_FIELD]
            ?? (int)($record[ContentRepository::CONTAINER_PARENT_FIELD] ?? 0);

        return $this->contentRepository->findAppendAnchorUid(
            $position->getIntoPageUid(),
            $colPos,
            $containerParentUid,
            0,
            $excludedUid
        );
    }
}
