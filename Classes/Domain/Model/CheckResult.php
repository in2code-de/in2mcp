<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Model;

readonly class CheckResult
{
    public function __construct(
        public CheckStatus $status,
        public string $title,
        public string $message,
    ) {
    }
}
