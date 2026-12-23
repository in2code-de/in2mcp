<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Model;

/**
 * Pages and languages a query is restricted to. Null is no restriction, an empty list matches nothing.
 */
readonly class RecordScope
{
    /**
     * @param list<int>|null $pageUids
     * @param list<int>|null $languageIds
     */
    public function __construct(
        public ?array $pageUids = null,
        public ?array $languageIds = null,
    ) {
    }

    public function isEmpty(): bool
    {
        return $this->pageUids === [] || $this->languageIds === [];
    }
}
