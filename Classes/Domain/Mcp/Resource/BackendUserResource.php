<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Mcp\Resource;

use In2code\In2mcp\Domain\Mcp\Tool\System\GetBackendUserTool;

class BackendUserResource implements ResourceInterface
{
    public function __construct(private readonly GetBackendUserTool $getBackendUserTool)
    {
    }

    public function getUri(): string
    {
        return 'typo3://user';
    }

    public function getName(): string
    {
        return 'backend_user';
    }

    public function getTitle(): string
    {
        return 'Backend user and system';
    }

    public function getDescription(): string
    {
        return 'The backend user this connection acts as, its permissions and workspace, and the system with its'
            . ' sites and languages - the same as the tool "get_backend_user"';
    }

    public function read(array $variables): array
    {
        return $this->getBackendUserTool->execute([]);
    }
}
