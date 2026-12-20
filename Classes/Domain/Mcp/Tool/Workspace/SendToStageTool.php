<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Mcp\Tool\Workspace;

use Doctrine\DBAL\Exception;
use In2code\In2mcp\Domain\Service\WorkspaceReviewService;
use In2code\In2mcp\Exception\DataHandlerException;
use In2code\In2mcp\Exception\TableNotAccessibleException;
use In2code\In2mcp\Exception\ToolExecutionException;
use In2code\In2mcp\Exception\UserNotFoundException;

class SendToStageTool extends AbstractWorkspaceReviewTool
{
    protected const DESTRUCTIVE = false;

    public function __construct(private readonly WorkspaceReviewService $workspaceReviewService)
    {
    }

    public function getName(): string
    {
        return 'send_to_stage';
    }

    public function getDescription(): string
    {
        return 'Sends changes of the current workspace to the next or the previous stage, like the buttons of the'
            . ' workspaces module - for example from "Editing" to "Ready to publish" so a reviewer can approve'
            . ' them. All changes of one call have to be in the same stage. TYPO3 may notify the people'
            . ' responsible for the new stage by email, depending on the workspace. Publishing itself is done'
            . ' with "publish_workspace_changes". Only works in a workspace.';
    }

    public function getParameters(): array
    {
        return [
            'records' => $this->getRecordsParameter(),
            'direction' => [
                'type' => 'string',
                'enum' => [WorkspaceReviewService::DIRECTION_NEXT, WorkspaceReviewService::DIRECTION_PREVIOUS],
                'description' => '"next" to send the changes on, "previous" to send them back',
                'default' => WorkspaceReviewService::DIRECTION_NEXT,
            ],
            'comment' => [
                'type' => 'string',
                'description' => 'Comment for the history and the notification, like the comment field of the'
                    . ' workspaces module',
                'default' => '',
            ],
        ];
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
        $stage = $this->workspaceReviewService->sendToStage(
            $records,
            $this->getDirectionArgument($arguments),
            $this->getStringArgument($arguments, 'comment')
        );

        return ['stage' => $stage, 'records' => $records];
    }

    /**
     * @param array<string, mixed> $arguments
     * @throws ToolExecutionException
     */
    private function getDirectionArgument(array $arguments): string
    {
        $direction = $this->getStringArgument($arguments, 'direction');
        $directions = [WorkspaceReviewService::DIRECTION_NEXT, WorkspaceReviewService::DIRECTION_PREVIOUS];
        if (in_array($direction, $directions, true) === false) {
            throw new ToolExecutionException(
                'Argument "direction" must be "' . implode('" or "', $directions) . '"',
                1797500907
            );
        }
        return $direction;
    }
}
