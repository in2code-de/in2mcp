<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Service;

use Doctrine\DBAL\Exception;
use In2code\In2mcp\Domain\Repository\PageRepository;
use In2code\In2mcp\Domain\Repository\RecordRepository;
use In2code\In2mcp\Exception\TableNotAccessibleException;
use In2code\In2mcp\Exception\UserNotFoundException;

/**
 * The DataHandler copies a page together with the records of every table the user may modify, for an
 * administrator that is every table. A copy would otherwise create records of tables MCP never writes, like the
 * frontend users of a storage folder or the TypoScript of a root page.
 */
class CopyAccessService
{
    public function __construct(
        private readonly TableAccessService $tableAccessService,
        private readonly PageRepository $pageRepository,
        private readonly RecordRepository $recordRepository,
    ) {
    }

    /**
     * @throws Exception
     * @throws TableNotAccessibleException
     * @throws UserNotFoundException
     */
    public function assertPageCopyable(int $pageUid, bool $withSubpages): void
    {
        $pageUids = $withSubpages ? $this->pageRepository->findSubtreeUids($pageUid) : [$pageUid];
        $refusedTables = $this->recordRepository->findTablesWithRecordsOnPages(
            $this->tableAccessService->getTablesRefusedInACopy(),
            $pageUids
        );

        if ($refusedTables !== []) {
            throw new TableNotAccessibleException(
                'The page can not be copied through MCP, because TYPO3 would copy its records of "'
                . implode('", "', $refusedTables) . '" along with it, and these tables are never written through'
                . ' MCP. Copy the page in the TYPO3 backend, or create a new page and copy its content elements'
                . ' with "copy_record".',
                1797500400
            );
        }
    }
}
