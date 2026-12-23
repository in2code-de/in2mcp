<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Mcp\Check;

use In2code\In2mcp\Domain\Model\CheckResult;
use In2code\In2mcp\Domain\Model\CheckStatus;
use In2code\In2mcp\Domain\Service\ConfigurationService;

readonly class EndpointPathCheck implements CheckInterface
{
    private const TITLE = 'Endpoint';

    public function __construct(private ConfigurationService $configurationService)
    {
    }

    public function check(): CheckResult
    {
        $path = $this->configurationService->getMcpServerPath();
        return $this->configurationService->isMcpServerPathValid()
            ? new CheckResult(CheckStatus::Ok, self::TITLE, 'The server answers on ' . $path)
            : new CheckResult(
                CheckStatus::Warning,
                self::TITLE,
                'The setting "mcpServerPath" holds "' . $this->configurationService->getConfiguredMcpServerPath()
                . '", which is no valid path. The server answers on ' . $path . ' instead.'
            );
    }
}
