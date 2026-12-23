<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Mcp\Check;

use In2code\In2mcp\Domain\Model\CheckResult;

/**
 * A check of in2mcp:doctor. Every implementation is collected automatically by the CheckRegistry.
 */
interface CheckInterface
{
    /**
     * A message of a warning or an error names the setting to change
     */
    public function check(): CheckResult;
}
