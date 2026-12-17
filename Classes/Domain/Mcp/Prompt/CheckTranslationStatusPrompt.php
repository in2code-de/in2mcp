<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Mcp\Prompt;

use In2code\In2mcp\Exception\ToolExecutionException;

class CheckTranslationStatusPrompt extends AbstractPrompt
{
    public function getName(): string
    {
        return 'check_translation_status';
    }

    public function getTitle(): string
    {
        return 'Check which pages lack a translation';
    }

    public function getDescription(): string
    {
        return 'Lists the pages and content elements below a page that have no translation in a language yet,'
            . ' without translating anything';
    }

    public function getArguments(): array
    {
        return [
            'pageUid' => [
                'description' => 'Uid of the page to start at, its subpages are checked as well',
                'required' => true,
            ],
            'languageId' => [
                'description' => 'Uid of the language to check, for example 1',
                'required' => true,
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

        return 'Check the translation status of the TYPO3 page ' . $pageUid . ' and its subpages for the language '
            . $languageId . '. Do not translate anything during the check.' . PHP_EOL . PHP_EOL
            . '1. Call "get_backend_user" and make sure the language ' . $languageId . ' exists in the site of the'
            . ' page and that the user may work in it.' . PHP_EOL
            . '2. Call "get_page_tree" to find the subpages of page ' . $pageUid . '. With many pages, ask the user'
            . ' whether to check all of them before going on.' . PHP_EOL
            . '3. For every page call "get_page" with languageId ' . $languageId . '. Note whether the page itself'
            . ' has a translation, and compare the content elements of the default language with the translated'
            . ' ones - "translationMode" tells whether the translation is connected, free, mixed or empty.'
            . PHP_EOL . PHP_EOL
            . 'Report a table of the pages with: page translation yes or no, number of content elements without'
            . ' a translation, and the translation mode. List mixed translations separately, because they need a'
            . ' decision. Answer in the language the user writes in. Only translate after the user agreed, with'
            . ' "localize_record".';
    }
}
