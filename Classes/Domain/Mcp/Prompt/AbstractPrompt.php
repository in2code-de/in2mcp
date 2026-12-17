<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Mcp\Prompt;

use In2code\In2mcp\Exception\ToolExecutionException;

abstract class AbstractPrompt implements PromptInterface
{
    public function getArguments(): array
    {
        return [];
    }

    public function isAvailable(): bool
    {
        return true;
    }

    /**
     * Arguments of a prompt are strings in the protocol, a number is checked here
     *
     * @param array<string, string> $arguments
     * @throws ToolExecutionException
     */
    protected function getNumberArgument(array $arguments, string $name, int $default): int
    {
        $value = trim((string)($arguments[$name] ?? ''));
        if ($value === '') {
            $this->assertOptional($name);
            return $default;
        }
        if (ctype_digit($value) === false) {
            throw new ToolExecutionException(
                'Argument "' . $name . '" of prompt "' . $this->getName() . '" has to be a number, not "' . $value
                . '"',
                1797500700
            );
        }
        return (int)$value;
    }

    /**
     * @param array<string, string> $arguments
     * @throws ToolExecutionException
     */
    protected function getTextArgument(array $arguments, string $name): string
    {
        $value = trim((string)($arguments[$name] ?? ''));
        if ($value === '') {
            $this->assertOptional($name);
        }
        return $value;
    }

    /**
     * @throws ToolExecutionException
     */
    private function assertOptional(string $name): void
    {
        if ($this->getArguments()[$name]['required'] ?? false) {
            throw new ToolExecutionException(
                'Required argument "' . $name . '" is missing for prompt "' . $this->getName() . '"',
                1797500704
            );
        }
    }
}
