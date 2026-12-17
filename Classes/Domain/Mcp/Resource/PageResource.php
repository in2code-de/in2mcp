<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Mcp\Resource;

use In2code\In2mcp\Domain\Mcp\Tool\Page\GetPageTool;
use In2code\In2mcp\Exception\ToolExecutionException;

class PageResource implements ResourceInterface
{
    private const PAGE_UID = 'pageUid';

    public function __construct(private readonly GetPageTool $getPageTool)
    {
    }

    public function getUri(): string
    {
        return 'typo3://page/{' . self::PAGE_UID . '}';
    }

    public function getName(): string
    {
        return 'page';
    }

    public function getTitle(): string
    {
        return 'Page with its content';
    }

    public function getDescription(): string
    {
        return 'A page with all fields and its content elements by column, in the default language - the same as'
            . ' the tool "get_page"';
    }

    /**
     * @throws ToolExecutionException
     */
    public function read(array $variables): array
    {
        $pageUid = (string)($variables[self::PAGE_UID] ?? '');
        if (ctype_digit($pageUid) === false) {
            throw new ToolExecutionException('The page uid has to be a number, not "' . $pageUid . '"', 1797500600);
        }
        return $this->getPageTool->execute([self::PAGE_UID => (int)$pageUid]);
    }
}
