<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Mcp\Check;

use In2code\In2mcp\Domain\Model\CheckResult;
use In2code\In2mcp\Domain\Model\CheckStatus;

readonly class BackendLockCheck implements CheckInterface
{
    private const TITLE = 'Backend access';

    public function check(): CheckResult
    {
        return (int)($GLOBALS['TYPO3_CONF_VARS']['BE']['adminOnly'] ?? 0) === 0
            ? new CheckResult(CheckStatus::Ok, self::TITLE, 'The backend is not locked')
            : new CheckResult(
                CheckStatus::Warning,
                self::TITLE,
                'The backend is locked by [BE][adminOnly], editors are refused through MCP as well'
            );
    }
}
