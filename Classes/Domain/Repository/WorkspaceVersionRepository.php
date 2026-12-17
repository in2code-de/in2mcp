<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Repository;

use Doctrine\DBAL\Exception;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;

/**
 * The rows of workspace versions themselves, not overlaid on their live record: a change list needs to know
 * whether a version is new, changed, deleted or moved, which the overlay hides
 */
readonly class WorkspaceVersionRepository
{
    public function __construct(private ConnectionPool $connectionPool)
    {
    }

    /**
     * @param list<int> $uids
     * @return array<int, array<string, mixed>> Rows by uid
     * @throws Exception
     */
    public function findByUids(string $table, array $uids): array
    {
        if ($uids === []) {
            return [];
        }

        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()->removeAll()->add(new DeletedRestriction());
        $rows = $queryBuilder
            ->select('*')
            ->from($table)
            ->where(
                $queryBuilder->expr()->in('uid', $queryBuilder->createNamedParameter($uids, Connection::PARAM_INT_ARRAY))
            )
            ->executeQuery()
            ->fetchAllAssociative();

        return array_column($rows, null, 'uid');
    }
}
