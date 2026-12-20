<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Mcp\Tool\Record;

use In2code\In2mcp\Domain\Mcp\Tool\AbstractTool;
use In2code\In2mcp\Domain\Service\RecordRestorationService;

class RestoreRecordTool extends AbstractTool
{
    protected const DESTRUCTIVE = false;

    public function __construct(private readonly RecordRestorationService $recordRestorationService)
    {
    }

    public function getName(): string
    {
        return 'restore_record';
    }

    public function getDescription(): string
    {
        return 'Restores a deleted record like the recycler of the backend, for example after "delete_record".'
            . ' Restoring a page brings back the subpages, translations and records that were deleted together'
            . ' with it. A record on a deleted page can only be restored after its page. Works in the live'
            . ' workspace only. Returns every restored record; a restored page or content element keeps the'
            . ' hidden state it had before.';
    }

    public function getParameters(): array
    {
        return [
            'table' => [
                'type' => 'string',
                'description' => 'Table of the deleted record, for example "pages" or "tt_content"',
                'required' => true,
            ],
            'uid' => [
                'type' => 'integer',
                'description' => 'Uid of the deleted record',
                'required' => true,
            ],
        ];
    }

    public function execute(array $arguments): array
    {
        $table = $this->getStringArgument($arguments, 'table');
        $uid = $this->getIntArgument($arguments, 'uid');
        $restored = $this->recordRestorationService->restore($table, $uid);

        return ['restored' => true, 'table' => $table, 'uid' => $uid, 'restoredRecords' => $restored];
    }
}
