<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Mcp\Tool\Page;

use In2code\In2mcp\Domain\Mcp\Tool\AbstractTool;
use In2code\In2mcp\Domain\Model\RecordScope;
use In2code\In2mcp\Domain\Repository\PageRepository;
use In2code\In2mcp\Domain\Service\PagedScanService;
use In2code\In2mcp\Domain\Service\RecordScopeService;

class SearchPagesTool extends AbstractTool
{
    protected const READ_ONLY = true;

    private const MAX_LIMIT = 100;
    private const BATCH_SIZE = 100;

    public function __construct(
        private readonly PageRepository $pageRepository,
        private readonly PagedScanService $pagedScanService,
        private readonly RecordScopeService $recordScopeService,
    ) {
    }

    public function getName(): string
    {
        return 'search_pages';
    }

    public function getDescription(): string
    {
        return 'Searches pages by title, navigation title, subtitle or slug. Useful to find comparable pages,'
            . ' for example existing landing pages, before creating a new one.';
    }

    public function getParameters(): array
    {
        return [
            'searchTerm' => [
                'type' => 'string',
                'description' => 'Part of a title, navigation title, subtitle or slug',
                'required' => true,
            ],
            'limit' => [
                'type' => 'integer',
                'description' => 'Maximum number of pages returned, maximum ' . self::MAX_LIMIT,
                'default' => 20,
            ],
        ];
    }

    public function execute(array $arguments): array
    {
        $searchTerm = $this->getStringArgument($arguments, 'searchTerm');
        $scope = new RecordScope($this->recordScopeService->getPageUids());

        return $this->pagedScanService->collect(
            fn (int $offset): array => $this->pageRepository->search($searchTerm, $scope, self::BATCH_SIZE, $offset),
            fn (array $row): ?array => $this->pageRepository->prepareSearchedRow($row),
            max(1, min($this->getIntArgument($arguments, 'limit'), self::MAX_LIMIT)),
            0,
            self::BATCH_SIZE
        )['items'];
    }
}
