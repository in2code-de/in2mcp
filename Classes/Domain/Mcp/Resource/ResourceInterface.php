<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Mcp\Resource;

use Throwable;

/**
 * Read-only context a client can attach to a conversation. A resource reads through a reading tool, so it applies
 * exactly the permissions of that tool.
 */
interface ResourceInterface
{
    // A uri with a placeholder like "typo3://page/{pageUid}" is registered as a resource template
    public function getUri(): string;

    public function getName(): string;

    public function getTitle(): string;

    public function getDescription(): string;

    /**
     * @param array<string, string> $variables Values of the placeholders of the uri
     * @return array<string, mixed>
     * @throws Throwable
     */
    public function read(array $variables): array;
}
