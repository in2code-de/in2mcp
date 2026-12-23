<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Mcp\Check;

use Doctrine\DBAL\Exception;
use In2code\In2mcp\Domain\Model\CheckResult;
use In2code\In2mcp\Domain\Model\CheckStatus;
use In2code\In2mcp\Domain\Repository\BackendGroupRepository;
use In2code\In2mcp\Domain\Service\ConfigurationService;

readonly class UserAccessCheck implements CheckInterface
{
    private const TITLE = 'Users';

    public function __construct(
        private ConfigurationService $configurationService,
        private BackendGroupRepository $backendGroupRepository,
    ) {
    }

    /**
     * @throws Exception
     */
    public function check(): CheckResult
    {
        $groups = $this->backendGroupRepository->findTitlesWithMcpAccess();
        $groupMessage = $groups === []
            ? 'No backend group has the option "Use MCP clients", so no editor may use MCP.'
            : 'Editors of these backend groups may use MCP: ' . implode(', ', $groups) . '.';

        if ($this->configurationService->isAdministratorAccessAllowed()) {
            $result = new CheckResult(
                CheckStatus::Warning,
                self::TITLE,
                'Administrators may use MCP ("mcpServerAllowAdministrators"). A leaked credential of an administrator'
                . ' opens the whole installation, switch the setting off when it is not needed. ' . $groupMessage
            );
        } elseif ($groups === []) {
            $result = new CheckResult(
                CheckStatus::Error,
                self::TITLE,
                'Nobody may use MCP. Give a backend group the option "Use MCP clients" (Access Lists > Custom module'
                . ' options), administrators need the setting "mcpServerAllowAdministrators".'
            );
        } else {
            $result = new CheckResult(CheckStatus::Ok, self::TITLE, $groupMessage);
        }
        return $result;
    }
}
