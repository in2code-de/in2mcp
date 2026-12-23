<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Mcp\Check;

use In2code\In2mcp\Domain\Model\CheckResult;
use In2code\In2mcp\Domain\Model\CheckStatus;
use In2code\In2mcp\Domain\Service\ConfigurationService;

readonly class AuthenticationCheck implements CheckInterface
{
    private const TITLE = 'Authentication';

    public function __construct(private ConfigurationService $configurationService)
    {
    }

    public function check(): CheckResult
    {
        $methods = array_keys(array_filter([
            'OAuth' => $this->configurationService->isOAuthActivated(),
            'api key' => $this->configurationService->isApiKeyAuthenticationActivated(),
        ]));
        return $methods !== []
            ? new CheckResult(CheckStatus::Ok, self::TITLE, 'Clients connect with ' . implode(' or ', $methods))
            : new CheckResult(
                CheckStatus::Error,
                self::TITLE,
                'No client can connect. Switch on "oauth" or "apiKeyAuthentication" in the extension configuration.'
            );
    }
}
