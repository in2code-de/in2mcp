<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Model;

/**
 * Result of a tool that shows an image to the model, instead of describing it with data only
 */
readonly class ImageResult
{
    /**
     * @param string $content Binary content of the image
     * @param array<string, mixed> $description
     */
    public function __construct(
        public string $content,
        public string $mimeType,
        public array $description,
    ) {
    }
}
