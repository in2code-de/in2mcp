<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Mcp\Prompt;

use In2code\In2mcp\Exception\ToolExecutionException;

class CreatePageLikePrompt extends AbstractPrompt
{
    public function getName(): string
    {
        return 'create_page_like';
    }

    public function getTitle(): string
    {
        return 'Create a page like an existing one';
    }

    public function getDescription(): string
    {
        return 'Creates a new page about a topic with the structure and the content types of an existing page, as'
            . ' a hidden draft for review';
    }

    public function getArguments(): array
    {
        return [
            'sourcePageUid' => [
                'description' => 'Uid of the page whose structure is taken over',
                'required' => true,
            ],
            'topic' => [
                'description' => 'What the new page is about',
                'required' => true,
            ],
        ];
    }

    /**
     * @throws ToolExecutionException
     */
    public function getText(array $arguments): string
    {
        $sourcePageUid = $this->getNumberArgument($arguments, 'sourcePageUid', 0);
        $topic = $this->getTextArgument($arguments, 'topic');

        return 'Create a new TYPO3 page about the following topic, built like the existing page ' . $sourcePageUid
            . '.' . PHP_EOL . PHP_EOL . 'Topic: ' . $topic . PHP_EOL . PHP_EOL
            . '1. Call "get_backend_user" to see the workspace. In live a new page is visible as soon as it is'
            . ' not hidden any more, in a workspace it stays a draft - tell the user which one applies.' . PHP_EOL
            . '2. Call "get_page" for page ' . $sourcePageUid . ' and look at its content elements, their order,'
            . ' columns and types, and at the tone of its texts.' . PHP_EOL
            . '3. Propose the new page to the user: title, the content elements in their order and a short draft'
            . ' of each text. Wait for the agreement before you change anything.' . PHP_EOL
            . '4. Copy the page with "copy_record" (table "pages", uid ' . $sourcePageUid . ', "afterRecordUid" '
            . $sourcePageUid . ') and replace title, slug and the texts of the copied content elements with'
            . ' "update_page" and "update_content_element". Delete copied elements that do not fit with'
            . ' "delete_record", add missing ones with "create_content_element". Images are copied along: replace'
            . ' or remove them, never leave an image that belongs to the old topic.' . PHP_EOL
            . '5. Leave the page hidden, so an editor can review it, and name its uid at the end.' . PHP_EOL
            . PHP_EOL . 'Write the texts in the language and the style of the source page.';
    }
}
