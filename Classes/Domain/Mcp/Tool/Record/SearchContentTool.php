<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Mcp\Tool\Record;

use Doctrine\DBAL\Exception;
use In2code\In2mcp\Domain\Mcp\Tool\AbstractTool;
use In2code\In2mcp\Domain\Service\ContentSearchService;
use In2code\In2mcp\Exception\TableNotAccessibleException;
use In2code\In2mcp\Exception\ToolExecutionException;
use In2code\In2mcp\Exception\UserNotFoundException;

class SearchContentTool extends AbstractTool
{
    protected const READ_ONLY = true;

    private const DEFAULT_LIMIT = 10;
    private const MAXIMUM_LIMIT = 100;

    public function __construct(private readonly ContentSearchService $contentSearchService)
    {
    }

    public function getName(): string
    {
        return 'search_content';
    }

    public function getDescription(): string
    {
        return 'Full text search over all records the backend user may read, like the search of the TYPO3 backend:'
            . ' pages, content elements and records of other tables like news. Use it to find where a word, a name'
            . ' or a phone number appears on the website. Returns an excerpt of every matching field, call'
            . ' "get_record" or "get_page" for the full record. When "nextOffset" of a table is not null there'
            . ' are more matches: call it again with only this table in "tables" and that value as "offset".';
    }

    public function getParameters(): array
    {
        return [
            'searchTerm' => [
                'type' => 'string',
                'description' => 'One or more words. A record matches when it contains every word, in any field and'
                    . ' any order. A part of a word is enough, upper and lower case make no difference.',
                'required' => true,
            ],
            'tables' => [
                'type' => 'array',
                'items' => ['type' => 'string'],
                'description' => 'Only search these tables, for example ["pages", "tt_content"]. Leave it out to'
                    . ' search every table the user may read.',
                'default' => [],
            ],
            'pageUid' => [
                'type' => 'integer',
                'description' => 'Only this page and the pages below it. Leave it out for every page of the user.',
                'default' => 0,
            ],
            'languageId' => [
                'type' => 'integer',
                'description' => 'Language of the records, 0 is the default language. Leave it out to search every'
                    . ' language.',
                'default' => ContentSearchService::ANY_LANGUAGE,
            ],
            'limit' => [
                'type' => 'integer',
                'description' => 'Maximum number of records per table, at most ' . self::MAXIMUM_LIMIT,
                'default' => self::DEFAULT_LIMIT,
            ],
            'offset' => [
                'type' => 'integer',
                'description' => 'Where to continue the search in a single table: its "nextOffset"',
                'default' => 0,
            ],
        ];
    }

    /**
     * @throws Exception
     * @throws TableNotAccessibleException
     * @throws ToolExecutionException
     * @throws UserNotFoundException
     */
    public function execute(array $arguments): array
    {
        return $this->contentSearchService->search(
            $this->getStringArgument($arguments, 'searchTerm'),
            array_values(array_map('strval', $this->getArrayArgument($arguments, 'tables'))),
            $this->getIntArgument($arguments, 'pageUid'),
            $this->getIntArgument($arguments, 'languageId'),
            max(1, min(self::MAXIMUM_LIMIT, $this->getIntArgument($arguments, 'limit'))),
            max(0, $this->getIntArgument($arguments, 'offset'))
        );
    }
}
