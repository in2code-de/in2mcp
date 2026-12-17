<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Mcp\Executer;

use In2code\In2mcp\Domain\Mcp\Resource\ResourceInterface;
use In2code\In2mcp\Domain\Mcp\SdkCompatibility;
use In2code\In2mcp\Exception\ClientFacingException;
use Mcp\Schema\Content\TextResourceContents;
use Throwable;

/**
 * A message of in2mcp is written for the client and is passed on as the error the sdk shows. Any other exception
 * is left to the sdk, which logs it and answers with a generic error.
 */
abstract class AbstractResourceExecuter
{
    private const MIME_TYPE = 'application/json';
    private const JSON_FLAGS = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;

    public function __construct(protected readonly ResourceInterface $resource)
    {
    }

    /**
     * @param array<string, string> $variables
     * @throws Throwable
     */
    protected function readContents(string $uri, array $variables): TextResourceContents
    {
        try {
            $result = $this->resource->read($variables);
        } catch (ClientFacingException $exception) {
            throw SdkCompatibility::getResourceReadException($exception->getMessage());
        }
        return new TextResourceContents($uri, self::MIME_TYPE, json_encode($result, self::JSON_FLAGS));
    }
}
