<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Mcp\Prompt;

use In2code\In2mcp\Domain\Service\WorkspaceService;
use In2code\In2mcp\Exception\ToolExecutionException;

class ReviewWorkspaceChangesPrompt extends AbstractPrompt
{
    public function __construct(private readonly WorkspaceService $workspaceService)
    {
    }

    public function getName(): string
    {
        return 'review_workspace_changes';
    }

    public function getTitle(): string
    {
        return 'Summarize the changes of a workspace for a review';
    }

    public function getDescription(): string
    {
        return 'Summarizes the unpublished changes of the current workspace page by page, so they can be reviewed'
            . ' before they are published';
    }

    public function getArguments(): array
    {
        return [
            'pageUid' => [
                'description' => 'Only changes on this page and below it, leave it out for all',
                'required' => false,
            ],
        ];
    }

    public function isAvailable(): bool
    {
        return $this->workspaceService->isWorkspacesInstalled();
    }

    /**
     * @throws ToolExecutionException
     */
    public function getText(array $arguments): string
    {
        $pageUid = $this->getNumberArgument($arguments, 'pageUid', 0);
        $scope = $pageUid > 0 ? 'on the TYPO3 page ' . $pageUid . ' and below it' : 'of the TYPO3 workspace';

        return 'Summarize the unpublished changes ' . $scope . ' for a review. Do not change anything.' . PHP_EOL
            . PHP_EOL
            . '1. Call "get_backend_user" to see the current workspace. In live there is nothing to review - then'
            . ' show the workspaces of "get_workspaces" and ask which one to look at before switching with'
            . ' "switch_workspace".' . PHP_EOL
            . '2. Call "get_workspace_changes"' . ($pageUid > 0 ? ' with pageUid ' . $pageUid : '')
            . ' and page through all changes with "nextOffset".' . PHP_EOL
            . '3. For changed records call "get_record" to see the draft, and compare it with what the change is'
            . ' about. Deleted and moved records need special attention, because their effect is not visible on'
            . ' the record itself.' . PHP_EOL . PHP_EOL
            . 'Report the changes grouped by page: what changed, in which stage it is, and anything that looks'
            . ' unintended or incomplete - empty texts, placeholder content, missing translations, deleted content'
            . ' that other pages still link to (check with "find_references"). Answer in the language the user'
            . ' writes in. Afterwards offer to send the changes on with "send_to_stage" or to publish them with'
            . ' "publish_workspace_changes", but only do so when the user asks for it.';
    }
}
