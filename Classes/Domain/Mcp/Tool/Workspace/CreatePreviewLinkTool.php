<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Mcp\Tool\Workspace;

use Doctrine\DBAL\Exception;
use In2code\In2mcp\Domain\Mcp\Tool\AbstractTool;
use In2code\In2mcp\Domain\Service\PreviewLinkService;
use In2code\In2mcp\Domain\Service\WorkspaceService;
use In2code\In2mcp\Exception\ToolExecutionException;
use In2code\In2mcp\Exception\UserNotFoundException;

class CreatePreviewLinkTool extends AbstractTool
{
    protected const DESTRUCTIVE = false;

    public function __construct(
        private readonly PreviewLinkService $previewLinkService,
        private readonly WorkspaceService $workspaceService,
    ) {
    }

    public function getName(): string
    {
        return 'create_preview_link';
    }

    public function getDescription(): string
    {
        return 'Creates a preview link of a page in the current workspace, like the button of the workspaces'
            . ' module, to show the unpublished changes to someone without a backend login. Anyone who has the'
            . ' link sees every unpublished change of the whole workspace until "expiresAt" - only hand it to the'
            . ' people who are meant to see them. Only works in a workspace, and only if the installation allows'
            . ' it (setting "previewLinks").';
    }

    public function getParameters(): array
    {
        return [
            'pageUid' => [
                'type' => 'integer',
                'description' => 'Uid of the page to preview',
                'required' => true,
            ],
            'languageId' => [
                'type' => 'integer',
                'description' => 'Language of the preview, 0 is the default language',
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
        $link = $this->previewLinkService->createLink(
            $this->getIntArgument($arguments, 'pageUid'),
            $this->getIntArgument($arguments, 'languageId')
        );

        return [
            'workspaceId' => $this->workspaceService->getWorkspaceId(),
            ...$link,
        ];
    }
}
