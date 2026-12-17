<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Repository;

use Doctrine\DBAL\Exception;
use TYPO3\CMS\Core\Database\ConnectionPool;

// sys_preview is written by the core when it builds a preview link, this extension only reads its expiry
readonly class PreviewLinkRepository
{
    private const TABLE_NAME = 'sys_preview';

    public function __construct(private ConnectionPool $connectionPool)
    {
    }

    /**
     * @throws Exception
     */
    public function findEndtime(string $keyword): int
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE_NAME);
        $endtime = $queryBuilder
            ->select('endtime')
            ->from(self::TABLE_NAME)
            ->where($queryBuilder->expr()->eq('keyword', $queryBuilder->createNamedParameter($keyword)))
            ->executeQuery()
            ->fetchOne();
        return $endtime === false ? 0 : (int)$endtime;
    }
}
