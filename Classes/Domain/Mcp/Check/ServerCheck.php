<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Mcp\Check;

use In2code\In2mcp\Domain\Model\CheckResult;
use In2code\In2mcp\Domain\Model\CheckStatus;
use In2code\In2mcp\Domain\Service\ConfigurationService;
use Throwable;

readonly class ServerCheck implements CheckInterface
{
    private const TITLE = 'Server';

    public function __construct(private ConfigurationService $configurationService)
    {
    }

    public function check(): CheckResult
    {
        return $this->isActivated()
            ? new CheckResult(CheckStatus::Ok, self::TITLE, 'The MCP server is switched on')
            : new CheckResult(
                CheckStatus::Error,
                self::TITLE,
                'The MCP server is off, the endpoint answers like an unknown page of the backend. Switch on "mcpServer"'
                . ' in the extension configuration.'
            );
    }

    // The setting does not exist before the extension configuration was saved for the first time
    private function isActivated(): bool
    {
        try {
            return $this->configurationService->isMcpServerActivated();
        } catch (Throwable) {
            return false;
        }
    }
}
