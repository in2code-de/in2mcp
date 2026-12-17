<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Service;

use Doctrine\DBAL\Exception;
use In2code\In2mcp\Domain\Repository\PageRepository;
use In2code\In2mcp\Domain\Repository\PreviewLinkRepository;
use In2code\In2mcp\Exception\ToolExecutionException;
use In2code\In2mcp\Exception\UserNotFoundException;
use InvalidArgumentException;
use TYPO3\CMS\Core\Exception\SiteNotFoundException;
use TYPO3\CMS\Core\Routing\UnableToLinkToPageException;
use TYPO3\CMS\Core\Site\SiteFinder;
use TYPO3\CMS\Core\SysLog\Action\Database as SystemLogDatabaseAction;
use TYPO3\CMS\Workspaces\Preview\PreviewUriBuilder;

/**
 * Preview links of the workspaces module: the core stores a keyword in sys_preview that shows every unpublished
 * change of the current workspace to anyone who has the link, without a login, until it expires
 */
class PreviewLinkService
{
    private const KEYWORD_PARAMETER = 'ADMCMD_prev';
    private const PREVIEW_TABLE = 'sys_preview';

    public function __construct(
        private readonly ConfigurationService $configurationService,
        private readonly WorkspaceService $workspaceService,
        private readonly BackendUserService $backendUserService,
        private readonly PageRepository $pageRepository,
        private readonly PreviewLinkRepository $previewLinkRepository,
        private readonly SiteFinder $siteFinder,
        private readonly ?PreviewUriBuilder $previewUriBuilder = null,
    ) {
    }

    /**
     * @return array{url: string, expiresAt: string|null}
     * @throws Exception
     * @throws ToolExecutionException
     * @throws UserNotFoundException
     */
    public function createLink(int $pageUid, int $languageId): array
    {
        $this->assertPreviewLinksActivated();
        $this->workspaceService->assertInWorkspace();
        $this->assertPageAndLanguage($pageUid, $languageId);

        try {
            $url = (string)$this->previewUriBuilder?->buildUriForPage($pageUid, $languageId);
        } catch (UnableToLinkToPageException $exception) {
            throw new ToolExecutionException(
                'TYPO3 could not build a link to the page ' . $pageUid . ': ' . $exception->getMessage(),
                1797500512
            );
        }

        $endtime = $this->previewLinkRepository->findEndtime($this->getKeyword($url));
        $expiresAt = $endtime > 0 ? date(DATE_ATOM, $endtime) : null;
        $this->log($pageUid, $languageId, $expiresAt);
        return ['url' => $url, 'expiresAt' => $expiresAt];
    }

    /**
     * A link opens every draft of the workspace without login, so an administrator has to be able to trace it. The
     * keyword itself is never logged, it is the credential. Without a log entry the link is not handed out.
     *
     * @throws UserNotFoundException
     */
    private function log(int $pageUid, int $languageId, ?string $expiresAt): void
    {
        $this->backendUserService->logDatabaseAction(
            SystemLogDatabaseAction::INSERT,
            'MCP: Created a preview link of workspace {workspace} for page {page} in language {language},'
                . ' valid until {expiresAt}',
            [
                'workspace' => $this->workspaceService->getWorkspaceId(),
                'page' => $pageUid,
                'language' => $languageId,
                'expiresAt' => $expiresAt ?? 'unknown',
            ],
            self::PREVIEW_TABLE,
            $pageUid
        );
    }

    /**
     * @throws ToolExecutionException
     */
    private function assertPreviewLinksActivated(): void
    {
        if ($this->configurationService->isPreviewLinkActivated() === false) {
            throw new ToolExecutionException(
                'Preview links are switched off in the extension configuration of in2mcp (setting "previewLinks"),'
                . ' because anyone who has such a link sees every unpublished change of the workspace. Use'
                . ' "get_workspace_changes" to see the changes, or create the link in the workspaces module.',
                1797500508
            );
        }
    }

    /**
     * @throws Exception
     * @throws ToolExecutionException
     * @throws UserNotFoundException
     */
    private function assertPageAndLanguage(int $pageUid, int $languageId): void
    {
        if ($this->pageRepository->findByUid($pageUid) === null) {
            throw new ToolExecutionException(
                'The page ' . $pageUid . ' does not exist or the backend user may not see it',
                1797500516
            );
        }
        if ($this->backendUserService->isLanguageAllowed($languageId) === false) {
            throw new ToolExecutionException(
                'The backend user may not work in the language ' . $languageId,
                1797500520
            );
        }

        try {
            $this->siteFinder->getSiteByPageId($pageUid)->getLanguageById($languageId);
        } catch (SiteNotFoundException | InvalidArgumentException) {
            throw new ToolExecutionException(
                'The page ' . $pageUid . ' belongs to no site with the language ' . $languageId . '. Call'
                . ' "get_backend_user" to see the sites and their languages.',
                1797500524
            );
        }
    }

    private function getKeyword(string $url): string
    {
        parse_str((string)parse_url($url, PHP_URL_QUERY), $parameters);
        return (string)($parameters[self::KEYWORD_PARAMETER] ?? '');
    }
}
