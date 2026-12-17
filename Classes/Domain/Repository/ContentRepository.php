<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Repository;

use Doctrine\DBAL\Exception;
use In2code\In2mcp\Domain\Service\RecordPreparationService;
use In2code\In2mcp\Domain\Service\TcaService;
use In2code\In2mcp\Domain\Service\WorkspaceService;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;

/**
 * Reads content elements of a page
 */
readonly class ContentRepository
{
    public const TABLE_NAME = 'tt_content';

    /**
     * Field of b13/container that connects a content element to the container it lives in. Container columns
     * are shared by every container of a page, so the column alone does not identify a position.
     */
    public const CONTAINER_PARENT_FIELD = 'tx_container_parent';

    public function __construct(
        private RecordQueryBuilderFactory $recordQueryBuilderFactory,
        private TcaService $tcaService,
        private WorkspaceService $workspaceService,
        private RecordPreparationService $recordPreparationService,
    ) {
    }

    /**
     * @throws Exception
     */
    public function findByPage(int $pageUid, int $languageId = 0): array
    {
        $queryBuilder = $this->recordQueryBuilderFactory->create(self::TABLE_NAME);

        $contentElements = $queryBuilder
            ->select('*')
            ->from(self::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq(
                    'pid',
                    $queryBuilder->createNamedParameter($pageUid, Connection::PARAM_INT)
                ),
                $queryBuilder->expr()->eq(
                    'sys_language_uid',
                    $queryBuilder->createNamedParameter($languageId, Connection::PARAM_INT)
                )
            )
            ->orderBy('colPos')
            ->addOrderBy('sorting')
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map(
            fn (array $contentElement): array => $this->prepareContentElement($contentElement),
            $this->workspaceService->overlayRecords(self::TABLE_NAME, $contentElements)
        );
    }

    /**
     * Uid of the last content element of a column in sorting order, 0 if the column is empty.
     *
     * A container column has to be restricted to its container as well: every container of a page uses the same
     * column numbers, so without that restriction the last element of a foreign container would be returned and
     * the new element would end up in the wrong place.
     *
     * @throws Exception
     */
    public function findLastUidInColumn(
        int $pageUid,
        int $colPos,
        int $containerParentUid = 0,
        int $languageId = 0,
        int $excludedUid = 0
    ): int {
        $queryBuilder = $this->recordQueryBuilderFactory->create(self::TABLE_NAME);

        $queryBuilder
            ->select('uid')
            ->from(self::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter($pageUid, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq(
                    'colPos',
                    $queryBuilder->createNamedParameter($colPos, Connection::PARAM_INT)
                ),
                $queryBuilder->expr()->eq(
                    'sys_language_uid',
                    $queryBuilder->createNamedParameter($languageId, Connection::PARAM_INT)
                )
            )
            ->orderBy('sorting', 'DESC')
            ->setMaxResults(1);
        $this->excludeUid($queryBuilder, $excludedUid);

        if ($this->isContainerInstalled()) {
            $queryBuilder->andWhere(
                $queryBuilder->expr()->eq(
                    self::CONTAINER_PARENT_FIELD,
                    $queryBuilder->createNamedParameter($containerParentUid, Connection::PARAM_INT)
                )
            );
        }

        $uid = $queryBuilder->executeQuery()->fetchOne();

        return $uid === false ? 0 : (int)$uid;
    }

    /**
     * Uid a new or moved element has to be anchored behind to end up at the end of its column, 0 when there is
     * nothing to anchor to and the element becomes the first one on the page.
     *
     * For a column of a container this is never 0: the first element of an empty container column is anchored
     * behind the last child of the container, or behind the container element itself.
     *
     * A moved element is passed as $excludedUid: it can not be anchored behind itself, and if it already is the
     * last one, it has to stay behind the one in front of it.
     *
     * @throws Exception
     */
    public function findAppendAnchorUid(
        int $pageUid,
        int $colPos,
        int $containerParentUid = 0,
        int $languageId = 0,
        int $excludedUid = 0
    ): int {
        $lastUid = $this->findLastUidInColumn($pageUid, $colPos, $containerParentUid, $languageId, $excludedUid);
        if ($lastUid > 0) {
            return $lastUid;
        }

        if ($containerParentUid > 0) {
            $lastInContainer = $this->findLastUidInContainer(
                $pageUid,
                $containerParentUid,
                $languageId,
                $excludedUid
            );
            return $lastInContainer > 0 ? $lastInContainer : $containerParentUid;
        }

        return 0;
    }

    /**
     * Uid of the last content element of a container in sorting order, over all of its columns, 0 if the
     * container is still empty.
     *
     * Container extensions expect every child to sort *after* its container element. A child that ends up in
     * front of it breaks the target calculation of the container extension for everything that follows, so a
     * new child is always anchored behind something that already belongs to the container.
     *
     * @throws Exception
     */
    public function findLastUidInContainer(
        int $pageUid,
        int $containerParentUid,
        int $languageId = 0,
        int $excludedUid = 0
    ): int {
        if ($this->isContainerInstalled() === false || $containerParentUid === 0) {
            return 0;
        }

        $queryBuilder = $this->recordQueryBuilderFactory->create(self::TABLE_NAME);

        $queryBuilder
            ->select('uid')
            ->from(self::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq('pid', $queryBuilder->createNamedParameter($pageUid, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq(
                    self::CONTAINER_PARENT_FIELD,
                    $queryBuilder->createNamedParameter($containerParentUid, Connection::PARAM_INT)
                ),
                $queryBuilder->expr()->eq(
                    'sys_language_uid',
                    $queryBuilder->createNamedParameter($languageId, Connection::PARAM_INT)
                )
            )
            ->orderBy('sorting', 'DESC')
            ->setMaxResults(1);
        $this->excludeUid($queryBuilder, $excludedUid);
        $uid = $queryBuilder->executeQuery()->fetchOne();

        return $uid === false ? 0 : (int)$uid;
    }

    private function excludeUid(QueryBuilder $queryBuilder, int $excludedUid): void
    {
        if ($excludedUid > 0) {
            $queryBuilder->andWhere(
                $queryBuilder->expr()->neq(
                    'uid',
                    $queryBuilder->createNamedParameter($excludedUid, Connection::PARAM_INT)
                )
            );
        }
    }

    /**
     * Whether b13/container is installed, which is the only reason the container field exists
     */
    public function isContainerInstalled(): bool
    {
        return $this->tcaService->isFieldOfTable(self::TABLE_NAME, self::CONTAINER_PARENT_FIELD);
    }

    /**
     * @throws Exception
     */
    public function findByUid(int $uid): ?array
    {
        $queryBuilder = $this->recordQueryBuilderFactory->create(self::TABLE_NAME);

        $contentElement = $queryBuilder
            ->select('*')
            ->from(self::TABLE_NAME)
            ->where($queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT)))
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchAssociative();

        $contentElement = $contentElement === false
            ? null
            : $this->workspaceService->overlayRecord(self::TABLE_NAME, $contentElement);

        return $contentElement === null ? null : $this->prepareContentElement($contentElement);
    }

    /**
     * @param array<string, mixed> $contentElement
     * @return array<string, mixed>
     */
    private function prepareContentElement(array $contentElement): array
    {
        return $this->recordPreparationService->prepare(self::TABLE_NAME, $contentElement);
    }
}
