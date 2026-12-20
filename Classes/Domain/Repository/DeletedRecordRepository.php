<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Repository;

use Doctrine\DBAL\Exception;
use In2code\In2mcp\Domain\Service\TcaService;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\DataHandling\History\RecordHistoryStore;
use TYPO3\CMS\Core\DataHandling\Model\CorrelationId;

// The history is only read to find the records of one delete action, it is never handed out to a client
readonly class DeletedRecordRepository
{
    private const HISTORY_TABLE = 'sys_history';
    private const LIVE_WORKSPACE = 0;
    private const DELETED = 1;
    private const SCOPE_START = '$';
    private const SCOPE_END = ':';
    private const PAGE_PERMISSION_FIELDS = ['uid', 'pid', 'perms_userid', 'perms_groupid', 'perms_user', 'perms_group',
        'perms_everybody'];

    public function __construct(
        private ConnectionPool $connectionPool,
        private TcaService $tcaService,
    ) {
    }

    /**
     * @return array{uid: int, pid: int, translationParent: int}|null
     * @throws Exception
     */
    public function findDeletedRecord(string $table, int $uid): ?array
    {
        return $this->findDeletedRecords($table, [$uid])[$uid] ?? null;
    }

    /**
     * @param list<int> $uids
     * @return array<int, array{uid: int, pid: int, translationParent: int}>
     * @throws Exception
     */
    public function findDeletedRecords(string $table, array $uids): array
    {
        $records = [];
        $deleteField = $this->tcaService->getSoftDeleteField($table);
        if ($deleteField !== null && $uids !== []) {
            $translationParentField = $this->tcaService->getTranslationParentField($table);
            foreach ($this->findDeletedRows($table, $uids, $deleteField, $translationParentField) as $row) {
                $records[(int)$row['uid']] = [
                    'uid' => (int)$row['uid'],
                    'pid' => (int)$row['pid'],
                    'translationParent' => (int)($row[$translationParentField] ?? 0),
                ];
            }
        }
        return $records;
    }

    /**
     * @return array<string, mixed>|null the fields the core calculates the permissions of a page from
     * @throws Exception
     */
    public function findDeletedPagePermissions(int $uid): ?array
    {
        $queryBuilder = $this->getQueryBuilder(PageRepository::TABLE_NAME);
        $page = $queryBuilder
            ->select(...self::PAGE_PERMISSION_FIELDS)
            ->from(PageRepository::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq(
                    'deleted',
                    $queryBuilder->createNamedParameter(self::DELETED, Connection::PARAM_INT)
                )
            )
            ->executeQuery()
            ->fetchAssociative();
        return $page === false ? null : $page;
    }

    /**
     * Deleting a page deletes its subpages, translations and records in one run of the DataHandler, which writes
     * one correlation scope into the history for all of them
     *
     * @return array<string, list<int>> table => uids, the record itself included
     * @throws Exception
     */
    public function findDeletedInTheSameAction(string $table, int $uid): array
    {
        $records = [$table => [$uid]];
        $correlationId = $this->findCorrelationIdOfLastDelete($table, $uid);
        if ($correlationId !== '') {
            foreach ($this->findDeleteEntries($correlationId) as $row) {
                $records[(string)$row['tablename']][] = (int)$row['recuid'];
            }
        }
        return array_map(static fn (array $uids): array => array_values(array_unique($uids)), $records);
    }

    /**
     * @param list<int> $uids
     * @return list<array<string, mixed>>
     * @throws Exception
     */
    private function findDeletedRows(
        string $table,
        array $uids,
        string $deleteField,
        ?string $translationParentField
    ): array {
        $queryBuilder = $this->getQueryBuilder($table);
        $queryBuilder
            ->select('uid', 'pid')
            ->from($table)
            ->where(
                $queryBuilder->expr()->in(
                    'uid',
                    $queryBuilder->createNamedParameter($uids, Connection::PARAM_INT_ARRAY)
                ),
                $queryBuilder->expr()->eq(
                    $deleteField,
                    $queryBuilder->createNamedParameter(self::DELETED, Connection::PARAM_INT)
                )
            )
            ->orderBy('uid');
        if ($translationParentField !== null) {
            $queryBuilder->addSelect($translationParentField);
        }
        return $queryBuilder->executeQuery()->fetchAllAssociative();
    }

    /**
     * @return list<array<string, mixed>>
     * @throws Exception
     */
    private function findDeleteEntries(string $correlationId): array
    {
        $queryBuilder = $this->getQueryBuilder(self::HISTORY_TABLE);
        return $queryBuilder
            ->select('tablename', 'recuid')
            ->from(self::HISTORY_TABLE)
            ->where(
                $this->getSameActionConstraint($queryBuilder, $correlationId),
                ...$this->getDeleteActionConstraints($queryBuilder)
            )
            ->orderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative();
    }

    // Every record of one DataHandler run shares the scope of the correlation id, the subject differs per record
    private function getSameActionConstraint(QueryBuilder $queryBuilder, string $correlationId): string
    {
        $scope = CorrelationId::fromString($correlationId)->getScope();
        return $scope === null
            ? $queryBuilder->expr()->eq(
                'correlation_id',
                $queryBuilder->createNamedParameter($correlationId, Connection::PARAM_STR)
            )
            : $queryBuilder->expr()->like(
                'correlation_id',
                $queryBuilder->createNamedParameter(
                    '%' . self::SCOPE_START . $queryBuilder->escapeLikeWildcards($scope) . self::SCOPE_END . '%',
                    Connection::PARAM_STR
                )
            );
    }

    /**
     * @throws Exception
     */
    private function findCorrelationIdOfLastDelete(string $table, int $uid): string
    {
        $queryBuilder = $this->getQueryBuilder(self::HISTORY_TABLE);
        $correlationId = $queryBuilder
            ->select('correlation_id')
            ->from(self::HISTORY_TABLE)
            ->where(
                $queryBuilder->expr()->eq(
                    'tablename',
                    $queryBuilder->createNamedParameter($table, Connection::PARAM_STR)
                ),
                $queryBuilder->expr()->eq(
                    'recuid',
                    $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT)
                ),
                ...$this->getDeleteActionConstraints($queryBuilder)
            )
            ->orderBy('uid', 'DESC')
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchOne();
        return is_string($correlationId) ? $correlationId : '';
    }

    /**
     * @return list<string>
     */
    private function getDeleteActionConstraints(QueryBuilder $queryBuilder): array
    {
        return [
            $queryBuilder->expr()->eq(
                'actiontype',
                $queryBuilder->createNamedParameter(RecordHistoryStore::ACTION_DELETE, Connection::PARAM_INT)
            ),
            $queryBuilder->expr()->eq(
                'workspace',
                $queryBuilder->createNamedParameter(self::LIVE_WORKSPACE, Connection::PARAM_INT)
            ),
        ];
    }

    // Deleted records are exactly what is looked for here, so no restriction applies
    private function getQueryBuilder(string $table): QueryBuilder
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll();
        return $queryBuilder;
    }
}
