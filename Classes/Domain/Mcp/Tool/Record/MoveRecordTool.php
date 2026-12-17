<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Mcp\Tool\Record;

use Doctrine\DBAL\Exception;
use In2code\In2mcp\Domain\Mcp\Tool\AbstractPositioningTool;
use In2code\In2mcp\Domain\Repository\RecordRepository;
use In2code\In2mcp\Domain\Service\DataHandlerService;
use In2code\In2mcp\Domain\Service\RecordPositionService;
use In2code\In2mcp\Exception\DataHandlerException;
use In2code\In2mcp\Exception\TableNotAccessibleException;
use In2code\In2mcp\Exception\ToolExecutionException;
use In2code\In2mcp\Exception\UserNotFoundException;

class MoveRecordTool extends AbstractPositioningTool
{
    public function __construct(
        private readonly DataHandlerService $dataHandlerService,
        private readonly RecordPositionService $recordPositionService,
        private readonly RecordRepository $recordRepository,
    ) {
    }

    public function getName(): string
    {
        return 'move_record';
    }

    public function getDescription(): string
    {
        return 'Moves a record, either into a page or behind another record of the same table. Use it to sort'
            . ' pages in the tree or content elements within a column. Moving into a page appends the record at'
            . ' the end by default; pass "position": "start" to put it first. A content element changes its'
            . ' column or its container in the same step, by passing "colPos" and "containerParentUid" along'
            . ' with the move - the target alone only decides the position in the sorting.';
    }

    public function getParameters(): array
    {
        return [
            'table' => [
                'type' => 'string',
                'description' => 'Table of the record that is moved, for example "pages" or "tt_content"',
                'required' => true,
            ],
            'uid' => [
                'type' => 'integer',
                'description' => 'Uid of the record to move',
                'required' => true,
            ],
            ...$this->getPositionParameters('moved'),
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
        $position = $this->getPosition($arguments);
        $target = $this->recordPositionService->getMoveTarget($table, $uid, $position);
        $update = $this->recordPositionService->getUpdate($table, $position);

        $this->dataHandlerService->moveRecord($table, $uid, $target, $update);

        return [
            'moved' => true,
            'table' => $table,
            'uid' => $uid,
            'target' => $target,
            'update' => $update,
            'record' => $this->recordRepository->findByUid($table, $uid),
        ];
    }
}
