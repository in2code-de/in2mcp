<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Mcp\Tool\Workspace;

use Doctrine\DBAL\Exception;
use In2code\In2mcp\Domain\Mcp\Tool\AbstractTool;
use In2code\In2mcp\Domain\Service\WorkspaceChangeService;
use In2code\In2mcp\Domain\Service\WorkspaceService;
use In2code\In2mcp\Exception\ToolExecutionException;
use In2code\In2mcp\Exception\UserNotFoundException;

class GetWorkspaceChangesTool extends AbstractTool
{
    protected const READ_ONLY = true;

    private const DEFAULT_LIMIT = 50;
    private const MAXIMUM_LIMIT = 500;

    public function __construct(
        private readonly WorkspaceChangeService $workspaceChangeService,
        private readonly WorkspaceService $workspaceService,
    ) {
    }

    public function getName(): string
    {
        return 'get_workspace_changes';
    }

    public function getDescription(): string
    {
        return 'Lists the changes of the current workspace that are not published yet, newest first, like the'
            . ' workspaces module: every new, changed, deleted or moved record the backend user may see, with its'
            . ' stage. "uid" is the uid every other tool uses for the record, "pageUid" the page to look at (for'
            . ' a page that is the page itself). Only works in a workspace, not in live.';
    }

    public function getParameters(): array
    {
        return [
            'pageUid' => [
                'type' => 'integer',
                'description' => 'Only changes on this page and the pages below it. Leave it out for every page of'
                    . ' the user.',
                'default' => 0,
            ],
            'limit' => [
                'type' => 'integer',
                'description' => 'Maximum number of changes returned, maximum ' . self::MAXIMUM_LIMIT,
                'default' => self::DEFAULT_LIMIT,
            ],
            'offset' => [
                'type' => 'integer',
                'description' => 'Number of changes to skip, pass "nextOffset" of the previous call',
                'default' => 0,
            ],
        ];
    }

    /**
     * @throws Exception
     * @throws ToolExecutionException
     * @throws UserNotFoundException
     */
    public function execute(array $arguments): array
    {
        $limit = max(1, min(self::MAXIMUM_LIMIT, $this->getIntArgument($arguments, 'limit')));
        $offset = max(0, $this->getIntArgument($arguments, 'offset'));
        $changes = $this->workspaceChangeService->findChanges($this->getIntArgument($arguments, 'pageUid'));

        return [
            'workspaceId' => $this->workspaceService->getWorkspaceId(),
            'total' => count($changes),
            'limit' => $limit,
            'nextOffset' => $offset + $limit < count($changes) ? $offset + $limit : null,
            'changes' => array_slice($changes, $offset, $limit),
        ];
    }
}
