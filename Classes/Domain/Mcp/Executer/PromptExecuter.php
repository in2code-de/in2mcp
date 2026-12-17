<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Mcp\Executer;

use In2code\In2mcp\Domain\Mcp\Prompt\PromptInterface;
use In2code\In2mcp\Domain\Mcp\SdkCompatibility;
use In2code\In2mcp\Exception\ClientFacingException;
use Mcp\Schema\Content\PromptMessage;
use Mcp\Schema\Content\TextContent;
use Mcp\Schema\Enum\Role;
use Mcp\Server\ClientGateway;
use Mcp\Server\Handler\PromptHandlerInterface;
use Throwable;

// A message of in2mcp reaches the client, any other exception is logged by the sdk and answered generically
class PromptExecuter implements PromptHandlerInterface
{
    public function __construct(private readonly PromptInterface $prompt)
    {
    }

    /**
     * @throws Throwable
     */
    public function get(array $arguments, ClientGateway $gateway): PromptMessage
    {
        try {
            $text = $this->prompt->getText($this->getStringArguments($arguments));
        } catch (ClientFacingException $exception) {
            throw SdkCompatibility::getPromptGetException($exception->getMessage());
        }
        return new PromptMessage(Role::User, new TextContent($text));
    }

    /**
     * @return array<string, string>
     */
    private function getStringArguments(array $arguments): array
    {
        return array_map(
            static fn (mixed $value): string => is_scalar($value) ? (string)$value : '',
            $arguments
        );
    }
}
