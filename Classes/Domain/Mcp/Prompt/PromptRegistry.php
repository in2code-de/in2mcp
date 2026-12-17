<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Mcp\Prompt;

use Traversable;

readonly class PromptRegistry
{
    /**
     * @param Traversable<PromptInterface> $prompts
     */
    public function __construct(private Traversable $prompts)
    {
    }

    /**
     * @return list<PromptInterface>
     */
    public function getAvailablePrompts(): array
    {
        return array_values(array_filter(
            iterator_to_array($this->prompts, false),
            static fn (PromptInterface $prompt): bool => $prompt->isAvailable()
        ));
    }
}
