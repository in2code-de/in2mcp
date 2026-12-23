<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Repository;

use Doctrine\DBAL\Exception;
use In2code\In2mcp\Domain\Mcp\Authentication\BackendUserAuthenticator;
use TYPO3\CMS\Core\Database\ConnectionPool;

readonly class BackendGroupRepository
{
    private const TABLE_NAME = 'be_groups';

    public function __construct(private ConnectionPool $connectionPool)
    {
    }

    /**
     * @return list<string>
     * @throws Exception
     */
    public function findTitlesWithMcpAccess(): array
    {
        $option = BackendUserAuthenticator::PERMISSION_OPTIONS . ':' . BackendUserAuthenticator::PERMISSION_ACCESS;
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);
        $titles = $queryBuilder
            ->select('title')
            ->from(self::TABLE_NAME)
            ->where($queryBuilder->expr()->inSet('custom_options', $queryBuilder->expr()->literal($option)))
            ->orderBy('title')
            ->executeQuery()
            ->fetchFirstColumn();
        return array_map('strval', $titles);
    }
}
