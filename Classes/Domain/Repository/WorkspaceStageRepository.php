<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Repository;

use Doctrine\DBAL\Exception;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;

readonly class WorkspaceStageRepository
{
    private const TABLE_NAME = 'sys_workspace_stage';

    public function __construct(private ConnectionPool $connectionPool)
    {
    }

    /**
     * @return list<int> in the order of the workspace record
     * @throws Exception
     */
    public function findCustomStageUids(int $workspaceId): array
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);
        $uids = $queryBuilder
            ->select('uid')
            ->from(self::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq(
                    'parentid',
                    $queryBuilder->createNamedParameter($workspaceId, Connection::PARAM_INT)
                )
            )
            ->orderBy('sorting')
            ->executeQuery()
            ->fetchFirstColumn();
        return array_map('intval', $uids);
    }
}
