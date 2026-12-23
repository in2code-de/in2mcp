<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Repository;

use Doctrine\DBAL\Exception;
use In2code\In2mcp\Domain\Model\PageTreeBudget;
use In2code\In2mcp\Domain\Model\RecordScope;
use In2code\In2mcp\Domain\Service\BackendUserService;
use In2code\In2mcp\Domain\Service\RecordPreparationService;
use In2code\In2mcp\Domain\Service\TcaService;
use In2code\In2mcp\Domain\Service\WorkspaceService;
use In2code\In2mcp\Exception\UserNotFoundException;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\Query\QueryBuilder;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;

/**
 * Reads pages restricted to what the authenticated backend user is allowed to see
 */
readonly class PageRepository
{
    public const TABLE_NAME = 'pages';

    private const DEFAULT_LANGUAGE = 0;
    /**
     * Shown by the page tree of the backend to everybody, even where doktype and hidden are exclude fields
     */
    private const TREE_FIELDS = ['uid', 'pid', 'title', 'slug', 'doktype', 'hidden', 'sorting'];

    /**
     * Exclude fields, returned and searched only for a user who may read them
     */
    private const OPTIONAL_TREE_FIELDS = ['nav_title'];
    private const OPTIONAL_SEARCH_FIELDS = ['nav_title', 'subtitle'];
    private const SEARCH_FIELDS = ['title', 'slug'];

    public function __construct(
        private RecordQueryBuilderFactory $recordQueryBuilderFactory,
        private BackendUserService $backendUserService,
        private TcaService $tcaService,
        private WorkspaceService $workspaceService,
        private RecordPreparationService $recordPreparationService,
        private RecordScopeRestriction $recordScopeRestriction,
    ) {
    }

    /**
     * @throws Exception
     * @throws UserNotFoundException
     */
    public function findByUid(int $uid): ?array
    {
        $queryBuilder = $this->getQueryBuilder();
        $page = $queryBuilder
            ->select('*')
            ->from(self::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT)),
                $queryBuilder->expr()->and($this->backendUserService->getPagePermissionClause())
            )
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchAssociative();

        $page = $page === false ? null : $this->workspaceService->overlayRecord(self::TABLE_NAME, $page);
        if ($page === null || $this->backendUserService->isInWebMount($uid) === false) {
            return null;
        }

        return $this->prepareRecord($page);
    }

    /**
     * @param array<string, mixed> $page
     * @return array<string, mixed>
     */
    private function prepareRecord(array $page): array
    {
        return $this->recordPreparationService->prepare(self::TABLE_NAME, $page);
    }

    /**
     * The translation of a page in a language, null when there is none. The caller has checked the page itself
     * and the language already.
     *
     * @throws Exception
     */
    public function findTranslation(int $pageUid, int $languageId): ?array
    {
        $queryBuilder = $this->getQueryBuilder();
        $translation = $queryBuilder
            ->select('*')
            ->from(self::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq(
                    (string)$this->tcaService->getTranslationParentField(self::TABLE_NAME),
                    $queryBuilder->createNamedParameter($pageUid, Connection::PARAM_INT)
                ),
                $queryBuilder->expr()->eq(
                    (string)$this->tcaService->getLanguageField(self::TABLE_NAME),
                    $queryBuilder->createNamedParameter($languageId, Connection::PARAM_INT)
                )
            )
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchAssociative();

        $translation = $translation === false
            ? null
            : $this->workspaceService->overlayRecord(self::TABLE_NAME, $translation);
        return $translation === null ? null : $this->prepareRecord($translation);
    }

    /**
     * Whether the page is deleted and would be readable otherwise - the recycler of the backend shows it under the
     * same conditions, so telling a client about it reveals nothing the user could not see.
     *
     * @throws Exception
     * @throws UserNotFoundException
     */
    public function isDeletedPageReadable(int $uid): bool
    {
        $queryBuilder = $this->getQueryBuilder();
        $queryBuilder->getRestrictions()->removeByType(DeletedRestriction::class);
        $parentUid = $queryBuilder
            ->select('pid')
            ->from(self::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq('uid', $queryBuilder->createNamedParameter($uid, Connection::PARAM_INT)),
                $queryBuilder->expr()->eq('deleted', $queryBuilder->createNamedParameter(1, Connection::PARAM_INT)),
                $queryBuilder->expr()->and($this->backendUserService->getPagePermissionClause())
            )
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchOne();

        return $parentUid !== false && $this->backendUserService->isInWebMount((int)$parentUid);
    }

    /**
     * Builds the page tree below a given page as a nested structure
     *
     * @throws Exception
     * @throws UserNotFoundException
     */
    /**
     * @return array{tree: list<array<string, mixed>>, truncated: bool}
     * @throws Exception
     * @throws UserNotFoundException
     */
    public function findTree(int $parentUid, int $depth, int $languageId, int $maximumPages): array
    {
        $budget = new PageTreeBudget($maximumPages);
        $tree = $this->buildTree($parentUid, $depth, $languageId, $budget);
        return ['tree' => $tree, 'truncated' => $budget->isTruncated()];
    }

    /**
     * @return list<array<string, mixed>>
     * @throws Exception
     * @throws UserNotFoundException
     */
    private function buildTree(int $parentUid, int $depth, int $languageId, PageTreeBudget $budget): array
    {
        if ($depth < 1) {
            return [];
        }

        // An editor sees the tree of its page mounts, not the tree of the installation. Pages above a mount can
        // be readable by permission and are still outside the reach of that user.
        if ($parentUid === 0 && $this->backendUserService->hasFullTreeAccess() === false) {
            return $this->findMountedTrees($depth, $languageId, $budget);
        }

        if ($parentUid > 0 && $this->backendUserService->isInWebMount($parentUid) === false) {
            return [];
        }

        $queryBuilder = $this->getQueryBuilder();
        $pages = $queryBuilder
            ->select(...$this->getTreeFields())
            ->from(self::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq(
                    'pid',
                    $queryBuilder->createNamedParameter($parentUid, Connection::PARAM_INT)
                ),
                $queryBuilder->expr()->eq(
                    'sys_language_uid',
                    $queryBuilder->createNamedParameter($languageId, Connection::PARAM_INT)
                ),
                $queryBuilder->expr()->and($this->backendUserService->getPagePermissionClause())
            )
            ->orderBy('sorting')
            // One more than the budget allows, so a cut is noticed without loading the rest
            ->setMaxResults($budget->getRemainingPages() + 1)
            ->executeQuery()
            ->fetchAllAssociative();

        $tree = [];
        foreach ($this->workspaceService->overlayRecords(self::TABLE_NAME, $pages) as $page) {
            if ($budget->take() === false) {
                break;
            }
            $page['doktypeName'] = $this->tcaService->getPageTypeName((int)$page['doktype']);
            $page['children'] = $this->buildTree((int)$page['uid'], $depth - 1, $languageId, $budget);
            $tree[] = $page;
        }

        return $tree;
    }

    /**
     * Rows as they are stored, for prepareSearchedRow()
     *
     * @return list<array<string, mixed>>
     * @throws Exception
     * @throws UserNotFoundException
     */
    public function search(string $searchTerm, RecordScope $scope, int $limit, int $offset = 0): array
    {
        $queryBuilder = $this->getQueryBuilder();
        $searchParameter = $queryBuilder->createNamedParameter(
            '%' . $queryBuilder->escapeLikeWildcards($searchTerm) . '%'
        );

        $this->restrictToReadableLanguages($queryBuilder);
        $this->recordScopeRestriction->apply($queryBuilder, self::TABLE_NAME, $scope);
        return $queryBuilder
            ->select(...$this->getTreeFields())
            ->from(self::TABLE_NAME)
            ->andWhere(
                $queryBuilder->expr()->or(...array_map(
                    static fn (string $fieldName): string => (string)$queryBuilder->expr()->like(
                        $fieldName,
                        $searchParameter
                    ),
                    [
                        ...self::SEARCH_FIELDS,
                        ...$this->tcaService->filterReadableFields(self::TABLE_NAME, self::OPTIONAL_SEARCH_FIELDS),
                    ]
                )),
                $queryBuilder->expr()->and($this->backendUserService->getPagePermissionClause())
            )
            ->orderBy('title')
            ->addOrderBy('uid')
            ->setMaxResults($limit)
            ->setFirstResult($offset)
            ->executeQuery()
            ->fetchAllAssociative();
    }

    /**
     * The page as it looks in the workspace, null when it is deleted there or outside of the page mounts
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>|null
     * @throws UserNotFoundException
     */
    public function prepareSearchedRow(array $row): ?array
    {
        $page = $this->workspaceService->overlayRecord(self::TABLE_NAME, $row);
        return $page !== null && $this->backendUserService->isInWebMount((int)$page['uid']) ? $page : null;
    }

    /**
     * The page mounts of the backend user as roots of the tree
     *
     * @throws Exception
     * @throws UserNotFoundException
     */
    private function findMountedTrees(int $depth, int $languageId, PageTreeBudget $budget): array
    {
        $tree = [];
        foreach ($this->backendUserService->getWebMounts() as $mountUid) {
            if ($budget->take() === false) {
                break;
            }
            $queryBuilder = $this->getQueryBuilder();
            $page = $queryBuilder
                ->select(...$this->getTreeFields())
                ->from(self::TABLE_NAME)
                ->where(
                    $queryBuilder->expr()->eq(
                        'uid',
                        $queryBuilder->createNamedParameter($mountUid, Connection::PARAM_INT)
                    ),
                    $queryBuilder->expr()->and($this->backendUserService->getPagePermissionClause())
                )
                ->setMaxResults(1)
                ->executeQuery()
                ->fetchAssociative();

            $page = $page === false ? null : $this->workspaceService->overlayRecord(self::TABLE_NAME, $page);
            if ($page === null) {
                continue;
            }

            $page['doktypeName'] = $this->tcaService->getPageTypeName((int)$page['doktype']);
            $page['children'] = $this->buildTree($mountUid, $depth - 1, $languageId, $budget);
            $tree[] = $page;
        }

        return $tree;
    }

    /**
     * @return list<int> the page itself and all pages below it in the default language, hidden ones included
     * @throws Exception
     */
    public function findSubtreeUids(int $rootUid): array
    {
        return $this->collectSubtreeUids($rootUid);
    }

    /**
     * Leaves out a page the user may not read together with everything below it, like isInWebMount() of the core. The
     * root page itself is not checked.
     *
     * @return list<int>
     * @throws Exception
     * @throws UserNotFoundException
     */
    public function findReadableSubtreeUids(int $rootUid): array
    {
        return $this->collectSubtreeUids($rootUid, $this->backendUserService->getPagePermissionClause());
    }

    /**
     * @return list<int>
     * @throws Exception
     */
    private function collectSubtreeUids(int $rootUid, string $permissionClause = '1=1'): array
    {
        $subtreeUids = [$rootUid];
        $parentUids = [$rootUid];
        while ($parentUids !== []) {
            $queryBuilder = $this->getQueryBuilder();
            $childUids = $queryBuilder
                ->select('uid')
                ->from(self::TABLE_NAME)
                ->where(
                    $queryBuilder->expr()->in(
                        'pid',
                        $queryBuilder->createNamedParameter($parentUids, Connection::PARAM_INT_ARRAY)
                    ),
                    $queryBuilder->expr()->eq(
                        'sys_language_uid',
                        $queryBuilder->createNamedParameter(0, Connection::PARAM_INT)
                    ),
                    $queryBuilder->expr()->and($permissionClause)
                )
                ->executeQuery()
                ->fetchFirstColumn();
            $parentUids = array_values(array_diff(array_map('intval', $childUids), $subtreeUids));
            $subtreeUids = array_merge($subtreeUids, $parentUids);
        }
        return $subtreeUids;
    }

    /**
     * Uid of the last child of a page in sorting order, 0 if the page has no children. Needed to append a new
     * page at the end, because DataHandler puts a record with a positive pid at the very beginning.
     *
     * @throws Exception
     */
    public function findLastChildUid(int $parentUid): int
    {
        $queryBuilder = $this->getQueryBuilder();
        $uid = $queryBuilder
            ->select('uid')
            ->from(self::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->eq(
                    'pid',
                    $queryBuilder->createNamedParameter($parentUid, Connection::PARAM_INT)
                ),
                $queryBuilder->expr()->eq('sys_language_uid', $queryBuilder->createNamedParameter(0, Connection::PARAM_INT))
            )
            ->orderBy('sorting', 'DESC')
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchOne();

        return $uid === false ? 0 : (int)$uid;
    }

    /**
     * Translations only in the languages the user may access - the default language stays, because the page tree
     * of the backend shows its pages to everybody
     *
     * @throws UserNotFoundException
     */
    private function restrictToReadableLanguages(QueryBuilder $queryBuilder): void
    {
        $allowedLanguageIds = $this->backendUserService->getAllowedLanguageIds();
        if ($allowedLanguageIds !== null) {
            $queryBuilder->andWhere($queryBuilder->expr()->in(
                'sys_language_uid',
                $queryBuilder->createNamedParameter(
                    array_values(array_unique([self::DEFAULT_LANGUAGE, ...$allowedLanguageIds])),
                    Connection::PARAM_INT_ARRAY
                )
            ));
        }
    }

    /**
     * @return list<string>
     * @throws UserNotFoundException
     */
    private function getTreeFields(): array
    {
        return [
            ...self::TREE_FIELDS,
            ...$this->tcaService->filterReadableFields(self::TABLE_NAME, self::OPTIONAL_TREE_FIELDS),
        ];
    }

    /**
     * Uids in the default language of the pages with this slug, with and without a trailing slash
     *
     * @return list<int>
     * @throws Exception
     * @throws UserNotFoundException
     */
    public function findUidsBySlug(string $slug, int $languageId): array
    {
        $slug = '/' . trim($slug, '/');
        $translationParentField = (string)$this->tcaService->getTranslationParentField(self::TABLE_NAME);
        $queryBuilder = $this->getQueryBuilder();
        $rows = $queryBuilder
            ->select('uid', $translationParentField)
            ->from(self::TABLE_NAME)
            ->where(
                $queryBuilder->expr()->in(
                    'slug',
                    $queryBuilder->createNamedParameter(
                        array_unique([$slug, rtrim($slug, '/') . '/']),
                        Connection::PARAM_STR_ARRAY
                    )
                ),
                $queryBuilder->expr()->eq(
                    (string)$this->tcaService->getLanguageField(self::TABLE_NAME),
                    $queryBuilder->createNamedParameter($languageId, Connection::PARAM_INT)
                ),
                $queryBuilder->expr()->and($this->backendUserService->getPagePermissionClause())
            )
            ->orderBy('uid')
            ->executeQuery()
            ->fetchAllAssociative();

        return array_map(
            static fn (array $row): int => (int)$row[$translationParentField] > 0
                ? (int)$row[$translationParentField]
                : (int)$row['uid'],
            $rows
        );
    }

    private function getQueryBuilder(): QueryBuilder
    {
        return $this->recordQueryBuilderFactory->create(self::TABLE_NAME);
    }
}
