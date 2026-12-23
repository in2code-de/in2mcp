<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Repository;

use Doctrine\DBAL\Exception;
use In2code\In2mcp\Domain\Model\RecordScope;
use In2code\In2mcp\Domain\Service\TcaService;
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
        private RecordScopeRestriction $recordScopeRestriction,
    ) {
    }

    /**
     * Raw rows, in a workspace the versions of changed records next to the live records
     *
     * @param list<string> $fields Names of existing fields, they go into the query as identifiers
     * @param list<string> $words
     * @return list<array<string, mixed>>
     * @throws Exception
     */
    public function find(
        string $table,
        array $fields,
        array $words,
        RecordScope $scope,
        int $limit,
        int $offset
    ): array {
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
        $this->recordScopeRestriction->apply($queryBuilder, $table, $scope);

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
}
