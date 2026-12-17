<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Mcp\Executer;

use Mcp\Schema\Content\TextResourceContents;
use Mcp\Server\ClientGateway;
use Mcp\Server\Handler\ResourceTemplateHandlerInterface;

class ResourceTemplateExecuter extends AbstractResourceExecuter implements ResourceTemplateHandlerInterface
{
    public function read(string $uri, array $variables, ClientGateway $gateway): TextResourceContents
    {
        return $this->readContents($uri, $variables);
    }
}
