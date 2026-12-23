<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Repository;

use In2code\In2mcp\Domain\Model\RecordScope;
use In2code\In2mcp\Domain\Service\TcaService;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\Query\Expression\CompositeExpression;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;

readonly class RecordScopeRestriction
{
    private const LIVE_UID_FIELD = 't3ver_oid';
    private const NOTHING = '1=0';

    public function __construct(private TcaService $tcaService)
    {
    }

    public function apply(QueryBuilder $queryBuilder, string $table, RecordScope $scope): void
    {
        if ($scope->isEmpty()) {
            $queryBuilder->andWhere(self::NOTHING);
            return;
        }

        if ($scope->pageUids !== null) {
            $queryBuilder->andWhere($this->createPageCondition($queryBuilder, $table, $scope->pageUids));
        }
        $languageField = $this->tcaService->getLanguageField($table);
        if ($scope->languageIds !== null && $languageField !== null) {
            $queryBuilder->andWhere($queryBuilder->expr()->in(
                $languageField,
                $queryBuilder->createNamedParameter($scope->languageIds, Connection::PARAM_INT_ARRAY)
            ));
        }
    }

    /**
     * @param list<int> $pageUids
     */
    private function createPageCondition(
        QueryBuilder $queryBuilder,
        string $table,
        array $pageUids
    ): string|CompositeExpression {
        // Not as parameters, a large page tree would exceed their maximum number
        $pageList = $queryBuilder->quoteArrayBasedValueListToIntegerList($pageUids);
        $condition = $queryBuilder->expr()->in('pid', $pageList);
        if ($table === PageRepository::TABLE_NAME) {
            $pageFields = array_filter([
                'uid',
                $this->tcaService->getTranslationParentField($table),
                $this->tcaService->isWorkspaceAware($table) ? self::LIVE_UID_FIELD : null,
            ]);
            $condition = $queryBuilder->expr()->or(...array_map(
                static fn (string $pageField): string => $queryBuilder->expr()->in($pageField, $pageList),
                array_values($pageFields)
            ));
        }
        return $condition;
    }
}
