<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Repository;

use In2code\In2mcp\Domain\Service\WorkspaceService;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\WorkspaceRestriction;

/**
 * Query builder for the records a backend user works on. Hidden records stay visible, because an editor sees them
 * in the backend as well. Deleted ones and the versions of other workspaces do not.
 */
readonly class RecordQueryBuilderFactory
{
    public function __construct(
        private ConnectionPool $connectionPool,
        private WorkspaceService $workspaceService,
    ) {
    }

    // With versions, a changed record of the workspace is found as live record and as version
    public function create(string $table, bool $withVersions = false): QueryBuilder
    {
        $queryBuilder = $this->connectionPool->getQueryBuilderForTable($table);
        $queryBuilder->getRestrictions()
            ->removeAll()
            ->add(new DeletedRestriction())
            ->add(new WorkspaceRestriction($this->workspaceService->getWorkspaceId(), $withVersions));
        return $queryBuilder;
    }
}
