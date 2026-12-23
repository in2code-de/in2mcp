<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Service;

use Doctrine\DBAL\Exception;
use In2code\In2mcp\Domain\Repository\FileRepository;
use In2code\In2mcp\Exception\ToolExecutionException;
use In2code\In2mcp\Exception\UserNotFoundException;
use Throwable;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\ResourceFactory;

readonly class FileAccessService
{
    public function __construct(
        private FileRepository $fileRepository,
        private ResourceFactory $resourceFactory,
        private BackendUserService $backendUserService,
    ) {
    }

    /**
     * A file outside the file mounts is reported as not found, so the answer does not tell that it exists.
     *
     * @throws Exception
     * @throws ToolExecutionException
     * @throws UserNotFoundException
     */
    public function getFile(int $fileUid): File
    {
        $fileMounts = $this->backendUserService->hasFullFileAccess()
            ? null
            : $this->backendUserService->getFileMounts();
        $file = null;
        if ($this->fileRepository->findFileByUid($fileUid, $fileMounts) !== null) {
            try {
                $file = $this->resourceFactory->getFileObject($fileUid);
            } catch (Throwable) {
                $file = null;
            }
        }

        if (($file instanceof File) === false || $file->isDeleted()) {
            throw new ToolExecutionException(
                'There is no file with uid ' . $fileUid . ' that this backend user can access.'
                . ' Call "search_files" to find the uid of a file.',
                1756802200
            );
        }
        return $file;
    }
}
