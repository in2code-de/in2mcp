<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Mcp\Prompt;

use Throwable;

/**
 * A ready-made task a client offers its user, for example as a slash command. A prompt only writes the
 * instruction - the work is done by the model with the tools, so the permissions of the tools apply.
 */
interface PromptInterface
{
    public function getName(): string;

    public function getTitle(): string;

    public function getDescription(): string;

    /**
     * @return array<string, array{description: string, required: bool}>
     */
    public function getArguments(): array;

    // A prompt whose tools can not work in this installation is not offered at all
    public function isAvailable(): bool;

    /**
     * @param array<string, string> $arguments
     * @throws Throwable
     */
    public function getText(array $arguments): string;
}
