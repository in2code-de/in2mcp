<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Mcp\Executer;

use Mcp\Schema\Content\TextResourceContents;
use Mcp\Server\ClientGateway;
use Mcp\Server\Handler\ResourceHandlerInterface;

class ResourceExecuter extends AbstractResourceExecuter implements ResourceHandlerInterface
{
    public function read(string $uri, ClientGateway $gateway): TextResourceContents
    {
        return $this->readContents($uri, []);
    }
}
