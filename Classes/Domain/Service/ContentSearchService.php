<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Service;

use Doctrine\DBAL\Exception;
use In2code\In2mcp\Domain\Repository\PageRepository;
use In2code\In2mcp\Domain\Repository\RecordSearchRepository;
use In2code\In2mcp\Exception\TableNotAccessibleException;
use In2code\In2mcp\Exception\ToolExecutionException;
use In2code\In2mcp\Exception\UserNotFoundException;
use TYPO3\CMS\Backend\Utility\BackendUtility;

/**
 * Searches the same tables and fields as the live search of the backend, which does not look at exclude fields -
 * here a field the user may not read is not searched, otherwise a match would tell what is in it. For the same reason
 * pages and languages are restricted in the query already: "nextOffset" counts its rows.
 */
readonly class ContentSearchService
{
    public const ANY_LANGUAGE = -2;

    private const ALL_LANGUAGES = -1;
    private const DEFAULT_LANGUAGE = 0;
    private const MAXIMUM_WORDS = 10;
    private const BATCH_SIZE = 100;

    public function __construct(
        private RecordSearchRepository $recordSearchRepository,
        private PageRepository $pageRepository,
        private TableAccessService $tableAccessService,
        private RecordAccessService $recordAccessService,
        private TcaService $tcaService,
        private WorkspaceService $workspaceService,
        private BackendUserService $backendUserService,
        private PagedScanService $pagedScanService,
        private TextExcerptService $textExcerptService,
    ) {
    }

    /**
     * @param list<string> $tables Empty for every table the user may read
     * @return array{searchTerm: string, searchedTables: list<string>, results: list<array<string, mixed>>}
     * @throws Exception
     * @throws TableNotAccessibleException
     * @throws ToolExecutionException
     * @throws UserNotFoundException
     */
    public function search(
        string $searchTerm,
        array $tables,
        int $pageUid,
        int $languageId,
        int $limit,
        int $offset
    ): array {
        $words = $this->getWords($searchTerm);
        if ($offset > 0 && count($tables) !== 1) {
            throw new ToolExecutionException(
                'An "offset" belongs to a single table, pass exactly this table in "tables"',
                1798020004
            );
        }
        if ($languageId !== self::ANY_LANGUAGE) {
            $this->recordAccessService->assertLanguageReadable($languageId);
        }

        $pageUids = $this->getPageUids(max(0, $pageUid));
        $searchedTables = $this->getSearchedTables($tables);
        $results = [];
        foreach ($searchedTables as $table) {
            $result = $this->searchTable($table, $words, $pageUids, $languageId, $limit, $offset);
            if ($result['records'] !== [] || $result['nextOffset'] !== null) {
                $results[] = $result;
            }
        }

        return ['searchTerm' => $searchTerm, 'searchedTables' => $searchedTables, 'results' => $results];
    }

    /**
     * @return list<string>
     * @throws ToolExecutionException
     */
    private function getWords(string $searchTerm): array
    {
        $words = preg_split('~\s+~u', $searchTerm, -1, PREG_SPLIT_NO_EMPTY);
        $words = $words === false ? [] : array_values(array_unique($words));
        if ($words === [] || count($words) > self::MAXIMUM_WORDS) {
            throw new ToolExecutionException(
                'The "searchTerm" has to contain 1 to ' . self::MAXIMUM_WORDS . ' words',
                1798020000
            );
        }
        return $words;
    }

    /**
     * @return list<int>|null Null for no restriction
     * @throws Exception
     * @throws ToolExecutionException
     * @throws UserNotFoundException
     */
    private function getPageUids(int $pageUid): ?array
    {
        if ($pageUid > 0 && $this->pageRepository->findByUid($pageUid) === null) {
            throw new ToolExecutionException(
                'The page ' . $pageUid . ' does not exist or the backend user may not see it',
                1798020008
            );
        }
        if ($pageUid === 0 && $this->backendUserService->hasFullTreeAccess()) {
            return null;
        }

        $rootUids = $pageUid > 0 ? [$pageUid] : array_filter(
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
     * The same languages as RecordAccessService, which allows the default language of the page tree to everybody
     *
     * @return list<int>|null Null for no restriction
     * @throws UserNotFoundException
     */
    private function getLanguageIds(string $table, int $languageId): ?array
    {
        $languageIds = $this->backendUserService->getAllowedLanguageIds();
        if ($languageId !== self::ANY_LANGUAGE) {
            $languageIds = [$languageId];
        } elseif ($languageIds !== null) {
            $languageIds[] = self::ALL_LANGUAGES;
            if ($table === PageRepository::TABLE_NAME) {
                $languageIds[] = self::DEFAULT_LANGUAGE;
            }
        }
        return $languageIds;
    }

    /**
     * @param list<string> $tables
     * @return list<string>
     * @throws TableNotAccessibleException
     * @throws UserNotFoundException
     */
    private function getSearchedTables(array $tables): array
    {
        foreach ($tables as $table) {
            $this->tableAccessService->assertReadable($table);
        }
        if ($tables === []) {
            $tables = array_filter(
                $this->tableAccessService->getReadableTables(),
                fn (string $table): bool => $this->tcaService->isHiddenInBackend($table) === false
            );
        }
        return array_values(array_filter(
            array_unique($tables),
            fn (string $table): bool => $this->tcaService->getSearchableFields($table) !== []
        ));
    }

    /**
     * @param list<string> $words
     * @param list<int>|null $pageUids
     * @return array{table: string, label: string, records: list<array<string, mixed>>, nextOffset: ?int}
     * @throws Exception
     * @throws UserNotFoundException
     */
    private function searchTable(
        string $table,
        array $words,
        ?array $pageUids,
        int $languageId,
        int $limit,
        int $offset
    ): array {
        $fields = $this->tcaService->getSearchableFields($table);
        $languageIds = $this->getLanguageIds($table, $languageId);
        $result = $this->pagedScanService->collect(
            fn (int $batchOffset): array => $this->recordSearchRepository->find(
                $table,
                $fields,
                $words,
                $pageUids,
                $languageIds,
                self::BATCH_SIZE,
                $batchOffset
            ),
            fn (array $row): ?array => $this->describeRow($table, $row, $fields, $words),
            $limit,
            $offset,
            self::BATCH_SIZE
        );

        return [
            'table' => $table,
            'label' => $this->tcaService->getTableLabel($table),
            'records' => $result['items'],
            'nextOffset' => $result['nextOffset'],
        ];
    }

    /**
     * @param array<string, mixed> $row
     * @param list<string> $fields
     * @param list<string> $words
     * @return array<string, mixed>|null
     * @throws UserNotFoundException
     */
    private function describeRow(string $table, array $row, array $fields, array $words): ?array
    {
        $record = $this->workspaceService->getRecordOfSearchedRow($table, $row);
        if ($record === null || $this->recordAccessService->isRecordReadable($table, $record) === false) {
            return null;
        }

        $languageField = $this->tcaService->getLanguageField($table);
        $description = [
            'uid' => (int)$record['uid'],
            'pageUid' => $this->getPageUidOfRecord($table, $record),
            // The label may be a field the user can not read, so it is taken from the cleaned up record
            'title' => BackendUtility::getRecordTitle($table, $this->tcaService->cleanUpRecord($table, $record)),
        ];
        if ($languageField !== null) {
            $description['languageId'] = (int)($record[$languageField] ?? 0);
        }
        $description['matches'] = $this->getMatches($table, $record, $fields, $words);
        return $description;
    }

    /**
     * @param array<string, mixed> $record
     */
    private function getPageUidOfRecord(string $table, array $record): int
    {
        $pageUid = (int)($record['pid'] ?? 0);
        if ($table === PageRepository::TABLE_NAME) {
            $parentUid = (int)($record[$this->tcaService->getTranslationParentField($table) ?? ''] ?? 0);
            $pageUid = $parentUid > 0 ? $parentUid : (int)$record['uid'];
        }
        return $pageUid;
    }

    /**
     * Empty when only the database sees the match, whose collation may treat "e" and "é" as the same letter
     *
     * @param array<string, mixed> $record
     * @param list<string> $fields
     * @param list<string> $words
     * @return array<string, string> Field name to excerpt
     */
    private function getMatches(string $table, array $record, array $fields, array $words): array
    {
        $recordType = $this->tcaService->getRecordTypeOfRecord($table, $record);
        $matches = [];
        foreach ($fields as $field) {
            $isFieldOfType = $this->tcaService->getFieldDefinition($table, $field, $recordType) !== null;
            $excerpt = $isFieldOfType
                ? $this->textExcerptService->getExcerpt((string)($record[$field] ?? ''), $words)
                : null;
            if ($excerpt !== null) {
                $matches[$field] = $excerpt;
            }
        }
        return $matches;
    }
}
