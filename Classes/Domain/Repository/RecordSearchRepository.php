<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Repository;

use Doctrine\DBAL\Exception;
use In2code\In2mcp\Domain\Service\TcaService;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\Query\Expression\CompositeExpression;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;

/**
 * Builds the same conditions as the live search of the backend, whose DatabaseRecordProvider is internal
 */
readonly class RecordSearchRepository
{
    public function __construct(
        private RecordQueryBuilderFactory $recordQueryBuilderFactory,
        private TcaService $tcaService,
    ) {
    }

    /**
     * Raw rows, in a workspace the versions of changed records next to the live records
     *
     * @param list<string> $fields Names of existing fields, they go into the query as identifiers
     * @param list<string> $words
     * @param list<int>|null $pageUids Null for no restriction, an empty list finds nothing
     * @param list<int>|null $languageIds
     * @return list<array<string, mixed>>
     * @throws Exception
     */
    public function find(
        string $table,
        array $fields,
        array $words,
        ?array $pageUids,
        ?array $languageIds,
        int $limit,
        int $offset
    ): array {
        if ($pageUids === []) {
            return [];
        }

        $queryBuilder = $this->recordQueryBuilderFactory->create($table, true);
        $queryBuilder
            ->select('*')
            ->from($table)
            ->orderBy('uid', 'DESC')
            ->setMaxResults($limit)
            ->setFirstResult($offset);

        foreach ($words as $word) {
            $queryBuilder->andWhere($this->createWordCondition($queryBuilder, $table, $fields, $word));
        }
        if ($pageUids !== null) {
            $queryBuilder->andWhere($this->createPageCondition($queryBuilder, $table, $pageUids));
        }
        $languageField = $this->tcaService->getLanguageField($table);
        if ($languageIds !== null && $languageField !== null) {
            $queryBuilder->andWhere($queryBuilder->expr()->in(
                $languageField,
                $queryBuilder->createNamedParameter($languageIds, Connection::PARAM_INT_ARRAY)
            ));
        }

        return $queryBuilder->executeQuery()->fetchAllAssociative();
    }

    /**
     * @param list<string> $fields
     */
    private function createWordCondition(
        QueryBuilder $queryBuilder,
        string $table,
        array $fields,
        string $word
    ): CompositeExpression {
        $pattern = $queryBuilder->createNamedParameter(
            '%' . $queryBuilder->escapeLikeWildcards(mb_strtolower($word)) . '%'
        );
        $conditions = [];
        foreach ($fields as $field) {
            // Lower case, because a column with a binary collation would compare case-sensitive
            $condition = $queryBuilder->expr()->comparison(
                'LOWER(' . $queryBuilder->quoteIdentifier($field) . ')',
                'LIKE',
                $pattern
            );
            $conditions[] = $this->restrictToRecordTypes($queryBuilder, $table, $field, $condition);
        }
        return $queryBuilder->expr()->or(...$conditions);
    }

    // A field can still hold a value from before the type of the record was changed, which nobody sees any more
    private function restrictToRecordTypes(
        QueryBuilder $queryBuilder,
        string $table,
        string $field,
        string $condition
    ): string|CompositeExpression {
        $typeField = $this->tcaService->getRecordTypeField($table);
        $recordTypes = $this->tcaService->getRecordTypesWithoutField($table, $field);
        return $typeField === null || $recordTypes === []
            ? $condition
            : $queryBuilder->expr()->and(
                $condition,
                $queryBuilder->expr()->notIn(
                    $typeField,
                    $queryBuilder->quoteArrayBasedValueListToStringList($recordTypes)
                )
            );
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
                $this->tcaService->isWorkspaceAware($table) ? 't3ver_oid' : null,
            ]);
            $condition = $queryBuilder->expr()->or(...array_map(
                static fn (string $pageField): string => $queryBuilder->expr()->in($pageField, $pageList),
                array_values($pageFields)
            ));
        }
        return $condition;
    }
}
