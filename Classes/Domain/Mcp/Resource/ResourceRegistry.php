<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Mcp\Resource;

use Traversable;

readonly class ResourceRegistry
{
    /**
     * @param Traversable<ResourceInterface> $resources
     */
    public function __construct(private Traversable $resources)
    {
    }

    /**
     * @return list<ResourceInterface>
     */
    public function getResources(): array
    {
        return iterator_to_array($this->resources, false);
    }
}
