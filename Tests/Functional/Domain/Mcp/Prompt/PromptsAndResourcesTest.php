<?php

declare(strict_types=1);

namespace In2code\In2mcp\Tests\Functional\Domain\Mcp\Prompt;

use In2code\In2mcp\Domain\Mcp\Prompt\PromptInterface;
use In2code\In2mcp\Domain\Mcp\Prompt\PromptRegistry;
use In2code\In2mcp\Domain\Mcp\Resource\ResourceInterface;
use In2code\In2mcp\Domain\Mcp\Resource\ResourceRegistry;
use In2code\In2mcp\Domain\Mcp\Tool\ToolInterface;
use In2code\In2mcp\Domain\Mcp\Tool\ToolRegistry;
use In2code\In2mcp\Exception\ClientFacingException;
use In2code\In2mcp\Tests\Functional\AbstractFunctionalTestCase;
use PHPUnit\Framework\Attributes\Test;

final class PromptsAndResourcesTest extends AbstractFunctionalTestCase
{
    private const NO_NUMBER = 1797500700;
    private const MISSING_ARGUMENT = 1797500704;
    private const PAGE_UID_NO_NUMBER = 1797500600;

    protected array $coreExtensionsToLoad = ['workspaces'];

    #[Test]
    public function workspacePromptIsAvailableWithWorkspaces(): void
    {
        self::assertContains('review_workspace_changes', array_keys($this->getPrompts()));
    }

    // A prompt that names a renamed tool would send the model after something that does not exist
    #[Test]
    public function everyToolNamedInAPromptIsRegistered(): void
    {
        $this->loginAs(self::ADMIN);
        $toolNames = array_map(
            static fn (ToolInterface $tool): string => $tool->getName(),
            $this->get(ToolRegistry::class)->getTools()
        );
        $arguments = ['pageUid' => '2', 'languageId' => '1', 'sourcePageUid' => '2', 'topic' => 'Careers'];

        foreach ($this->getPrompts() as $name => $prompt) {
            preg_match_all('~"([a-z]+_[a-z_]+)"~', $prompt->getText($arguments), $matches);
            self::assertNotSame([], $matches[1], $name . ' names no tool');
            foreach ($matches[1] as $toolName) {
                self::assertContains($toolName, $toolNames, $name . ' names the unknown tool ' . $toolName);
            }
        }
    }

    #[Test]
    public function promptPutsItsArgumentsIntoTheInstruction(): void
    {
        $text = $this->getPrompts()['create_page_like']->getText(['sourcePageUid' => '6', 'topic' => 'Careers']);

        self::assertStringContainsString('Topic: Careers', $text);
        self::assertStringContainsString('"copy_record" (table "pages", uid 6', $text);
    }

    #[Test]
    public function optionalArgumentOfAPromptMayBeLeftOut(): void
    {
        $text = $this->getPrompts()['review_workspace_changes']->getText([]);

        self::assertStringContainsString('of the TYPO3 workspace', $text);
        self::assertStringNotContainsString('pageUid', $text);
    }

    #[Test]
    public function promptRefusesAMissingRequiredArgument(): void
    {
        $this->expectExceptionCode(self::MISSING_ARGUMENT);

        $this->getPrompts()['create_page_like']->getText(['sourcePageUid' => '6', 'topic' => ' ']);
    }

    #[Test]
    public function promptRefusesANumberArgumentThatIsNoNumber(): void
    {
        $this->expectExceptionCode(self::NO_NUMBER);

        $this->getPrompts()['check_translation_status']->getText(['pageUid' => '2', 'languageId' => '-1']);
    }

    #[Test]
    public function schemaResourceReturnsWhatTheToolReturns(): void
    {
        $this->loginAs(self::EDITOR);

        self::assertSame(
            $this->callTool('get_schema', ['table' => 'tt_content']),
            $this->getResource('schema')->read(['table' => 'tt_content'])
        );
    }

    #[Test]
    public function pageResourceRefusesAPageUidThatIsNoNumber(): void
    {
        $this->loginAs(self::ADMIN);

        try {
            $this->getResource('page')->read(['pageUid' => '1 OR 1=1']);
            self::fail('The page uid was accepted');
        } catch (ClientFacingException $exception) {
            self::assertSame(self::PAGE_UID_NO_NUMBER, $exception->getCode());
        }
    }

    /**
     * @return array<string, PromptInterface>
     */
    private function getPrompts(): array
    {
        $prompts = [];
        foreach ($this->get(PromptRegistry::class)->getAvailablePrompts() as $prompt) {
            $prompts[$prompt->getName()] = $prompt;
        }
        return $prompts;
    }

    private function getResource(string $name): ResourceInterface
    {
        $resources = array_filter(
            $this->get(ResourceRegistry::class)->getResources(),
            static fn (ResourceInterface $resource): bool => $resource->getName() === $name
        );
        self::assertCount(1, $resources);
        return reset($resources);
    }
}
