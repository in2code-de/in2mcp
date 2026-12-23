<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Mcp\Check;

use In2code\In2mcp\Domain\Model\CheckResult;
use Traversable;

readonly class CheckRegistry
{
    /**
     * @param Traversable<CheckInterface> $checks
     */
    public function __construct(private Traversable $checks)
    {
    }

    /**
     * @return list<CheckResult>
     */
    public function check(): array
    {
        return array_map(
            static fn (CheckInterface $check): CheckResult => $check->check(),
            iterator_to_array($this->checks, false)
        );
    }
}
