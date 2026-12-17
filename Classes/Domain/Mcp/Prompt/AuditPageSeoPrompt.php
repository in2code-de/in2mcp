<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Mcp\Prompt;

use In2code\In2mcp\Exception\ToolExecutionException;

class AuditPageSeoPrompt extends AbstractPrompt
{
    public function getName(): string
    {
        return 'audit_page_seo';
    }

    public function getTitle(): string
    {
        return 'Audit a page for SEO and accessibility';
    }

    public function getDescription(): string
    {
        return 'Checks title, description, headings and the alternative texts of the images of a page and suggests'
            . ' improvements, without changing anything';
    }

    public function getArguments(): array
    {
        return [
            'pageUid' => [
                'description' => 'Uid of the page to audit',
                'required' => true,
            ],
            'languageId' => [
                'description' => 'Language to audit, 0 (default) is the default language',
                'required' => false,
            ],
        ];
    }

    /**
     * @throws ToolExecutionException
     */
    public function getText(array $arguments): string
    {
        $pageUid = $this->getNumberArgument($arguments, 'pageUid', 0);
        $languageId = $this->getNumberArgument($arguments, 'languageId', 0);

        return 'Audit the TYPO3 page ' . $pageUid . ' in the language ' . $languageId . ' for SEO and'
            . ' accessibility. Do not change anything during the audit.' . PHP_EOL . PHP_EOL
            . '1. Call "get_page" with pageUid ' . $pageUid . ' and languageId ' . $languageId . '. Call'
            . ' "get_schema" with table "pages" to see which SEO fields this installation has - fields like'
            . ' `seo_title` or `og_title` only exist when EXT:seo is installed.' . PHP_EOL
            . '2. Check the page: a title and, if available, an SEO title of about 50 to 60 characters, a'
            . ' description of about 120 to 160 characters that describes this page and no other, and whether the'
            . ' page is hidden, excluded from search engines or has no slug.' . PHP_EOL
            . '3. Check the content elements: exactly one main heading, headings in a sensible order, no empty'
            . ' headers that look like an oversight, and texts that are not just placeholders.' . PHP_EOL
            . '4. Check every image of the content elements: does its file reference or the metadata of its file'
            . ' have an alternative text? Use "get_record" on the file references and "search_files" for the'
            . ' metadata. A decorative image may go without one.' . PHP_EOL . PHP_EOL
            . 'Report the findings as a short list, most important first, each with the record, the field and a'
            . ' concrete suggestion for the new value. Answer in the language the user writes in. Only change'
            . ' something after the user agreed, with "update_page", "update_content_element" or "update_record".';
    }
}
