<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Mcp\Tool\Record;

use Doctrine\DBAL\Exception;
use In2code\In2mcp\Domain\Mcp\Tool\AbstractPositioningTool;
use In2code\In2mcp\Domain\Repository\PageRepository;
use In2code\In2mcp\Domain\Repository\RecordRepository;
use In2code\In2mcp\Domain\Service\DataHandlerService;
use In2code\In2mcp\Domain\Service\RecordPositionService;
use In2code\In2mcp\Exception\DataHandlerException;
use In2code\In2mcp\Exception\TableNotAccessibleException;
use In2code\In2mcp\Exception\ToolExecutionException;
use In2code\In2mcp\Exception\UserNotFoundException;

class CopyRecordTool extends AbstractPositioningTool
{
    protected const DESTRUCTIVE = false;

    public function __construct(
        private readonly DataHandlerService $dataHandlerService,
        private readonly RecordPositionService $recordPositionService,
        private readonly RecordRepository $recordRepository,
    ) {
    }

    public function getName(): string
    {
        return 'copy_record';
    }

    public function getDescription(): string
    {
        return 'Copies a record like the "Copy" and "Paste" buttons of the backend, either into a page or behind'
            . ' another record of the same table. A copied page takes its content elements and other records'
            . ' along, its subpages only with "withSubpages". A copied content element takes its images and'
            . ' other child records along. Copying into a page appends the copy at the end by default; pass'
            . ' "position": "start" to put it first. A content element is copied into another column or'
            . ' container by passing "colPos" and "containerParentUid". TYPO3 may hide the copy or add "(copy)"'
            . ' to its title, depending on the configuration of the table - check the returned record.';
    }

    public function getParameters(): array
    {
        return [
            'table' => [
                'type' => 'string',
                'description' => 'Table of the record that is copied, for example "pages" or "tt_content"',
                'required' => true,
            ],
            'uid' => [
                'type' => 'integer',
                'description' => 'Uid of the record to copy',
                'required' => true,
            ],
            ...$this->getPositionParameters('copied'),
            'withSubpages' => [
                'type' => 'boolean',
                'description' => 'Pages only: copy the whole subtree of the page as well',
                'default' => false,
            ],
        ];
    }

    /**
     * @throws DataHandlerException
     * @throws Exception
     * @throws TableNotAccessibleException
     * @throws ToolExecutionException
     * @throws UserNotFoundException
     */
    public function execute(array $arguments): array
    {
        $table = $this->getStringArgument($arguments, 'table');
        $uid = $this->getIntArgument($arguments, 'uid');
        $withSubpages = (bool)$this->getArgument($arguments, 'withSubpages');
        if ($withSubpages && $table !== PageRepository::TABLE_NAME) {
            throw new ToolExecutionException('"withSubpages" can only be used for pages', 1797500408);
        }

        $position = $this->getPosition($arguments);
        $target = $this->recordPositionService->getCopyTarget($table, $uid, $position);
        $update = $this->recordPositionService->getUpdate($table, $position);
        $copyUid = $this->dataHandlerService->copyRecord($table, $uid, $target, $update, $withSubpages);

        return [
            'copied' => true,
            'table' => $table,
            'uid' => $uid,
            'copyUid' => $copyUid,
            'target' => $target,
            'record' => $this->recordRepository->findByUid($table, $copyUid),
        ];
    }
}
