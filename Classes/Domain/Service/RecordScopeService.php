<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Service;

use Doctrine\DBAL\Exception;
use In2code\In2mcp\Domain\Repository\PageRepository;
use In2code\In2mcp\Exception\UserNotFoundException;

/**
 * The pages and languages RecordAccessService allows, for the query itself: a row that is only dropped after reading it
 * still counts for the offset of the next page, which tells the user that there is a match.
 */
readonly class RecordScopeService
{
    private const ALL_LANGUAGES = -1;
    private const DEFAULT_LANGUAGE = 0;

    public function __construct(
        private BackendUserService $backendUserService,
        private PageRepository $pageRepository,
        private TcaService $tcaService,
    ) {
    }

    /**
     * @param int $rootPageUid Has to be a page the user may read, 0 for every page
     * @return list<int>|null
     * @throws Exception
     * @throws UserNotFoundException
     */
    public function getPageUids(int $rootPageUid = 0): ?array
    {
        if ($rootPageUid === 0 && $this->backendUserService->hasFullTreeAccess()) {
            return null;
        }

        $rootUids = $rootPageUid > 0 ? [$rootPageUid] : array_filter(
            $this->backendUserService->getWebMounts(),
            fn (int $mountUid): bool => $this->backendUserService->isInWebMount($mountUid)
        );
        $pageUids = array_map(
            fn (int $rootUid): array => $this->pageRepository->findReadableSubtreeUids($rootUid),
            array_values($rootUids)
        );
        return array_values(array_unique(array_merge(...$pageUids)));
    }

    /**
     * The default language of the page tree is allowed to everybody
     *
     * @param int|null $languageId Null for every language
     * @return list<int>|null
     * @throws UserNotFoundException
     */
    public function getLanguageIds(string $table, ?int $languageId): ?array
    {
        if ($this->tcaService->getLanguageField($table) === null) {
            return null;
        }

        $languageIds = $this->backendUserService->getAllowedLanguageIds();
        if ($languageIds !== null) {
            $languageIds[] = self::ALL_LANGUAGES;
            if ($table === PageRepository::TABLE_NAME) {
                $languageIds[] = self::DEFAULT_LANGUAGE;
            }
        }
        if ($languageId !== null) {
            $languageIds = $languageIds === null || in_array($languageId, $languageIds, true) ? [$languageId] : [];
        }
        return $languageIds;
    }
}
