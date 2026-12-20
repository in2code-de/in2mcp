<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Mcp\Tool\Workspace;

use Doctrine\DBAL\Exception;
use In2code\In2mcp\Domain\Service\WorkspaceReviewService;
use In2code\In2mcp\Exception\DataHandlerException;
use In2code\In2mcp\Exception\TableNotAccessibleException;
use In2code\In2mcp\Exception\ToolExecutionException;
use In2code\In2mcp\Exception\UserNotFoundException;

class PublishWorkspaceChangesTool extends AbstractWorkspaceReviewTool
{
    public function __construct(private readonly WorkspaceReviewService $workspaceReviewService)
    {
    }

    public function getName(): string
    {
        return 'publish_workspace_changes';
    }

    public function getDescription(): string
    {
        return 'Publishes changes of the current workspace, like the publish button of the workspaces module:'
            . ' visitors see them at once, the live version is replaced. Only for a user with publish access to'
            . ' the workspace; a workspace may also require the changes to be in the stage "Ready to publish"'
            . ' first ("send_to_stage"). Ask the person before publishing. Only works in a workspace.';
    }

    public function getParameters(): array
    {
        return ['records' => $this->getRecordsParameter()];
    }

    /**
     * @throws DataHandlerException
     * @throws Exception
     * @throws TableNotAccessibleException
     * @throws ToolExecutionException
     * @throws UserNotFoundException
     */
    public function execute(array $arguments): array
    {
        $records = $this->getRecordsArgument($arguments);
        $this->workspaceReviewService->publish($records);

        return ['published' => true, 'records' => $records];
    }
}
