<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Mcp\Tool\Workspace;

use In2code\In2mcp\Domain\Mcp\Tool\AbstractTool;
use In2code\In2mcp\Exception\ToolExecutionException;

abstract class AbstractWorkspaceReviewTool extends AbstractTool
{
    private const MAXIMUM_RECORDS = 100;

    /**
     * @return array<string, mixed>
     */
    protected function getRecordsParameter(): array
    {
        return [
            'type' => 'array',
            'items' => [
                'type' => 'object',
                'properties' => [
                    'table' => ['type' => 'string'],
                    'uid' => ['type' => 'integer'],
                ],
                'required' => ['table', 'uid'],
            ],
            'description' => 'The changes as "table" and "uid", exactly as "get_workspace_changes" returns them, 1 to '
                . self::MAXIMUM_RECORDS,
            'required' => true,
        ];
    }

    /**
     * @param array<string, mixed> $arguments
     * @return list<array{table: string, uid: int}>
     * @throws ToolExecutionException
     */
    protected function getRecordsArgument(array $arguments): array
    {
        $records = array_values($this->getArrayArgument($arguments, 'records'));
        $validRecords = array_filter(
            $records,
            static fn (mixed $record): bool => is_array($record)
                && is_string($record['table'] ?? null)
                && is_numeric($record['uid'] ?? null)
        );

        if ($records === [] || count($records) > self::MAXIMUM_RECORDS || count($validRecords) !== count($records)) {
            throw new ToolExecutionException(
                'Argument "records" of tool "' . $this->getName() . '" must be a list of 1 to '
                . self::MAXIMUM_RECORDS . ' objects with "table" and "uid"',
                1797500906
            );
        }
        return array_map(
            static fn (array $record): array => ['table' => $record['table'], 'uid' => (int)$record['uid']],
            $records
        );
    }
}
