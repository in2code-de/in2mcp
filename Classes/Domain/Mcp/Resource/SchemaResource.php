<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Mcp\Resource;

use In2code\In2mcp\Domain\Mcp\Tool\Schema\GetSchemaTool;

class SchemaResource implements ResourceInterface
{
    private const TABLE = 'table';

    public function __construct(private readonly GetSchemaTool $getSchemaTool)
    {
    }

    public function getUri(): string
    {
        return 'typo3://schema/{' . self::TABLE . '}';
    }

    public function getName(): string
    {
        return 'schema';
    }

    public function getTitle(): string
    {
        return 'Fields of a table';
    }

    public function getDescription(): string
    {
        return 'The fields of a table this backend user may see, with their types and allowed values - the same'
            . ' as the tool "get_schema" with "table"';
    }

    public function read(array $variables): array
    {
        return $this->getSchemaTool->execute([self::TABLE => (string)($variables[self::TABLE] ?? '')]);
    }
}
