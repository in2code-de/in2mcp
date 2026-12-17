<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Mcp\Tool;

use In2code\In2mcp\Domain\Model\RecordPosition;
use In2code\In2mcp\Exception\ToolExecutionException;

abstract class AbstractPositioningTool extends AbstractTool
{
    private const POSITION_START = 'start';
    private const POSITION_END = 'end';

    /**
     * @return array<string, array<string, mixed>>
     */
    protected function getPositionParameters(string $participle): array
    {
        return [
            'intoPageUid' => [
                'type' => 'integer',
                'description' => 'Uid of the page the record is ' . $participle . ' into. Use this or afterRecordUid.',
                'default' => 0,
            ],
            'afterRecordUid' => [
                'type' => 'integer',
                'description' => 'Uid of the record the ' . $participle . ' record is placed behind. Use this or'
                    . ' intoPageUid. A container element is a valid value here: the record is then placed behind'
                    . ' the whole container, not in front of its children.',
                'default' => 0,
            ],
            'position' => [
                'type' => 'string',
                'description' => 'Only for "intoPageUid": whether the record is appended at the end of its'
                    . ' column or put at the start of it',
                'enum' => [self::POSITION_END, self::POSITION_START],
                'default' => self::POSITION_END,
            ],
            'colPos' => [
                'type' => 'integer',
                'description' => 'Content elements only: column position the element gets. Pass it whenever the'
                    . ' element changes its column, otherwise it keeps the one it has.',
                'default' => RecordPosition::KEEP,
            ],
            'containerParentUid' => [
                'type' => 'integer',
                'description' => 'Content elements only: uid of the container the element belongs to afterwards,'
                    . ' or 0 to take it out of its container. Only written when "colPos" is given as well,'
                    . ' because a container position needs both.',
                'default' => RecordPosition::KEEP,
            ],
        ];
    }

    /**
     * @param array<string, mixed> $arguments
     * @throws ToolExecutionException
     */
    protected function getPosition(array $arguments): RecordPosition
    {
        return new RecordPosition(
            $this->getIntArgument($arguments, 'intoPageUid'),
            $this->getIntArgument($arguments, 'afterRecordUid'),
            $this->getStringArgument($arguments, 'position') === self::POSITION_START,
            $this->getIntArgument($arguments, 'colPos'),
            $this->getIntArgument($arguments, 'containerParentUid'),
        );
    }
}
