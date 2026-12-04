<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Service;

use Doctrine\DBAL\Exception;
use In2code\In2mcp\Exception\UserNotFoundException;

/**
 * Turns a database row into what a client gets to see: internal and empty fields removed, and every relation field
 * holding the list of related uids instead of the counter the database keeps
 */
readonly class RecordPreparationService
{
    public function __construct(
        private TcaService $tcaService,
        private InlineRelationService $inlineRelationService,
        private ManyToManyRelationService $manyToManyRelationService,
    ) {
    }

    /**
     * @param array<string, mixed> $record
     * @return array<string, mixed>
     * @throws Exception
     * @throws UserNotFoundException
     */
    public function prepare(string $table, array $record): array
    {
        return $this->manyToManyRelationService->resolveRecord(
            $table,
            $this->inlineRelationService->resolveRecord($table, $this->tcaService->cleanUpRecord($table, $record))
        );
    }
}
