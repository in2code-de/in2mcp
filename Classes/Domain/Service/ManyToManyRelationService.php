<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Service;

use TYPO3\CMS\Core\Database\RelationHandler;
use TYPO3\CMS\Core\Schema\Field\FieldTypeInterface;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * The database column of a field with an intermediate table, like the categories of a record, holds the number of
 * relations only, while the DataHandler expects the list of the related uids. A read replaces the number with that
 * list, so a client can pass it on to another record unchanged.
 */
class ManyToManyRelationService
{
    public function __construct(
        private readonly TcaService $tcaService,
        private readonly WorkspaceService $workspaceService,
    ) {
    }

    public function resolveRecord(string $table, array $record): array
    {
        $uid = (int)($record['uid'] ?? 0);
        $fields = $uid > 0 ? $this->tcaService->getManyToManyFields($table) : [];
        $relationUid = $fields !== [] ? $this->workspaceService->getVersionUid($table, $uid) : $uid;

        foreach ($fields as $fieldName => $field) {
            if (array_key_exists($fieldName, $record)) {
                $record[$fieldName] = implode(',', $this->findRelatedValues($table, $field, $relationUid));
            }
        }

        return $record;
    }

    /**
     * Uids of the related records, prefixed with their table when the field may relate to several tables
     *
     * @return list<string|int>
     */
    private function findRelatedValues(string $table, FieldTypeInterface $field, int $relationUid): array
    {
        // RelationHandler keeps the relations of one field as state, so a shared instance would mix them up
        $relationHandler = GeneralUtility::makeInstance(RelationHandler::class);
        $relationHandler->setWorkspaceId($this->workspaceService->getWorkspaceId());
        $relationHandler->initializeForField($table, $field, $relationUid);
        $relationHandler->processDeletePlaceholder();
        return array_values($relationHandler->getValueArray());
    }
}
