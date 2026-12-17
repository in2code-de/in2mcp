<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Mcp;

use In2code\In2mcp\Domain\Mcp\Converter\McpToolSchemaConverter;
use In2code\In2mcp\Domain\Mcp\Executer\PromptExecuter;
use In2code\In2mcp\Domain\Mcp\Executer\ResourceExecuter;
use In2code\In2mcp\Domain\Mcp\Executer\ResourceTemplateExecuter;
use In2code\In2mcp\Domain\Mcp\Executer\ToolExecuter;
use In2code\In2mcp\Domain\Mcp\Prompt\PromptInterface;
use In2code\In2mcp\Domain\Mcp\Prompt\PromptRegistry;
use In2code\In2mcp\Domain\Mcp\Resource\ResourceInterface;
use In2code\In2mcp\Domain\Mcp\Resource\ResourceRegistry;
use In2code\In2mcp\Domain\Mcp\Tool\ToolRegistry;
use Mcp\Schema\Prompt;
use Mcp\Schema\PromptArgument;
use Mcp\Schema\ResourceDefinition;
use Mcp\Schema\ResourceTemplate;
use Mcp\Server as LegacyServer;
use Mcp\Server\Builder;
use Mcp\Server\Server;
use Mcp\Server\Session\FileSessionStore;
use Psr\Log\LoggerInterface;
use TYPO3\CMS\Core\Core\Environment;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;

class ServerFactory
{
    protected const SERVER_NAME = 'TYPO3 in2mcp';
    protected const EXTENSION_KEY = 'in2mcp';
    protected const SESSION_DIRECTORY = 'in2mcp/mcp';
    protected const SESSION_TIME_TO_LIVE = 3600;
    protected const JSON = 'application/json';
    protected const INSTRUCTIONS = 'This server gives access to the content of a TYPO3 installation. Use the'
        . ' tools to read the page tree and the content of pages, and to create or change pages and content'
        . ' elements. All actions run with the permissions of the connected TYPO3 backend user, so a denied'
        . ' action means that this user is not allowed to perform it. Call "get_backend_user" first to learn'
        . ' about these permissions and the current workspace: in live (0) every change is visible at once, in'
        . ' a workspace it is a draft. Check it before changing anything, "switch_workspace" changes it. Before'
        . ' creating new content, look at comparable existing pages to follow the structure and the wording of'
        . ' the installation.';

    public function __construct(
        protected readonly ToolRegistry $toolRegistry,
        protected readonly PromptRegistry $promptRegistry,
        protected readonly ResourceRegistry $resourceRegistry,
        protected readonly McpToolSchemaConverter $toolSchemaConverter,
        protected readonly LoggerInterface $logger
    ) {
    }

    // A tool that is not registered can not be called, so read access is enforced by leaving the others out
    public function get(bool $isReadOnly = false): Server|LegacyServer
    {
        $builder = SdkCompatibility::getServerBuilder()
            ->setServerInfo(
                self::SERVER_NAME,
                ExtensionManagementUtility::getExtensionVersion(self::EXTENSION_KEY)
            )
            ->setInstructions(self::INSTRUCTIONS)
            ->setLogger($this->logger)
            ->setSession(new FileSessionStore($this->getSessionDirectory(), self::SESSION_TIME_TO_LIVE));

        foreach ($this->toolRegistry->getTools() as $tool) {
            if ($isReadOnly && $tool->isReadOnly() === false) {
                continue;
            }
            $builder->add($this->toolSchemaConverter->convert($tool), new ToolExecuter($tool, $this->logger));
        }
        // Prompts and resources only read, so a read only connection gets them as well
        foreach ($this->promptRegistry->getAvailablePrompts() as $prompt) {
            $builder->add($this->getPromptDefinition($prompt), new PromptExecuter($prompt));
        }
        foreach ($this->resourceRegistry->getResources() as $resource) {
            $this->addResource($builder, $resource);
        }

        return $builder->build();
    }

    protected function getPromptDefinition(PromptInterface $prompt): Prompt
    {
        $arguments = [];
        foreach ($prompt->getArguments() as $name => $argument) {
            $arguments[] = new PromptArgument($name, $argument['description'], $argument['required']);
        }
        return new Prompt($prompt->getName(), $prompt->getTitle(), $prompt->getDescription(), $arguments);
    }

    protected function addResource(Builder $builder, ResourceInterface $resource): void
    {
        $uri = $resource->getUri();
        $arguments = [$uri, $resource->getName(), $resource->getTitle(), $resource->getDescription(), self::JSON];
        if (str_contains($uri, '{')) {
            $builder->add(new ResourceTemplate(...$arguments), new ResourceTemplateExecuter($resource));
        } else {
            $builder->add(new ResourceDefinition(...$arguments), new ResourceExecuter($resource));
        }
    }

    /**
     * MCP sessions must be available in every request of a client, so they are stored in the filesystem
     */
    protected function getSessionDirectory(): string
    {
        return Environment::getVarPath() . '/' . self::SESSION_DIRECTORY;
    }
}
