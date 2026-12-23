<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Service;

use In2code\In2mcp\Domain\Model\ImageResult;
use In2code\In2mcp\Exception\ToolExecutionException;
use Throwable;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\FileProcessingAspect;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\ProcessedFile;

/**
 * Scales an image down for the model with the image processing of TYPO3, which keeps the result like a thumbnail of
 * the backend. The content decides whether a file is an image, not its extension.
 */
readonly class ImagePreviewService
{
    public const FILE_EXTENSIONS = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

    private const MIME_TYPES = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
    private const MAXIMUM_EDGES = [1024, 512];
    private const MAXIMUM_BYTES = 1000000;
    private const FILE_PROCESSING_ASPECT = 'fileProcessing';

    public function __construct(private Context $context)
    {
    }

    /**
     * @throws ToolExecutionException
     */
    public function getPreview(File $file): ImageResult
    {
        $this->assertReadable($file);
        if (in_array(strtolower($file->getExtension()), self::FILE_EXTENSIONS, true) === false) {
            throw new ToolExecutionException(
                'The file "' . $file->getName() . '" can not be shown, only ' . implode(', ', self::FILE_EXTENSIONS)
                . ' files can',
                1798024204
            );
        }

        try {
            $preview = $this->createPreview($file);
        } catch (Throwable $exception) {
            // The message of the storage or the image processor can contain paths of the server
            throw $this->getUnreadableImageException($file, $exception);
        }
        return $preview ?? throw $this->getUnreadableImageException($file);
    }

    /**
     * @throws ToolExecutionException
     */
    private function assertReadable(File $file): void
    {
        if ($file->getStorage()->checkFileActionPermission('read', $file) === false) {
            throw new ToolExecutionException(
                'The backend user is not allowed to read the file "' . $file->getName() . '"',
                1798024200
            );
        }
    }

    private function createPreview(File $file): ?ImageResult
    {
        $original = getimagesize($file->getForLocalProcessing(false));
        if ($original === false || in_array($original['mime'], self::MIME_TYPES, true) === false) {
            return null;
        }

        $preview = null;
        if ($file->getSize() <= self::MAXIMUM_BYTES) {
            $preview = $this->createResult($file, $file->getContents(), $original, self::MAXIMUM_EDGES[0]);
        }
        foreach (self::MAXIMUM_EDGES as $maximumEdge) {
            $preview ??= $this->createResult(
                $file,
                (string)$this->scale($file, $maximumEdge)->getContents(),
                $original,
                $maximumEdge
            );
        }
        return $preview;
    }

    // A backend request defers the processing to the request of the browser for the thumbnail, which never comes here
    private function scale(File $file, int $maximumEdge): ProcessedFile
    {
        $previousAspect = $this->context->hasAspect(self::FILE_PROCESSING_ASPECT)
            ? $this->context->getAspect(self::FILE_PROCESSING_ASPECT)
            : new FileProcessingAspect();
        $this->context->setAspect(self::FILE_PROCESSING_ASPECT, new FileProcessingAspect(false));
        try {
            return $file->process(
                ProcessedFile::CONTEXT_IMAGECROPSCALEMASK,
                ['maxWidth' => $maximumEdge, 'maxHeight' => $maximumEdge]
            );
        } finally {
            $this->context->setAspect(self::FILE_PROCESSING_ASPECT, $previousAspect);
        }
    }

    /**
     * Null when the image is still too large, which is the original when TYPO3 can not process images
     *
     * @param array<int|string, mixed> $original
     */
    private function createResult(File $file, string $content, array $original, int $maximumEdge): ?ImageResult
    {
        $size = $content === '' ? false : getimagesizefromstring($content);
        $isUsable = $size !== false
            && in_array($size['mime'], self::MIME_TYPES, true)
            && max($size[0], $size[1]) <= $maximumEdge
            && strlen($content) <= self::MAXIMUM_BYTES;

        return $isUsable === false ? null : new ImageResult($content, $size['mime'], [
            'uid' => $file->getUid(),
            'name' => $file->getName(),
            'identifier' => $file->getIdentifier(),
            'width' => $original[0],
            'height' => $original[1],
            'previewWidth' => $size[0],
            'previewHeight' => $size[1],
            'title' => (string)$file->getProperty('title'),
            'alternative' => (string)$file->getProperty('alternative'),
            'description' => (string)$file->getProperty('description'),
        ]);
    }

    private function getUnreadableImageException(File $file, ?Throwable $previous = null): ToolExecutionException
    {
        return new ToolExecutionException(
            'The file "' . $file->getName() . '" could not be shown: it is no valid image, it is missing in the storage'
            . ' or the image processing of this TYPO3 is not available',
            1798024208,
            $previous
        );
    }
}
