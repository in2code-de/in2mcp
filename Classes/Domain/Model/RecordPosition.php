<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Model;

readonly class RecordPosition
{
    // A negative column or container keeps the one the record already has
    public const KEEP = -1;

    public function __construct(
        private int $intoPageUid,
        private int $afterRecordUid,
        private bool $atStart,
        private int $colPos = self::KEEP,
        private int $containerParentUid = self::KEEP,
    ) {
    }

    public function getIntoPageUid(): int
    {
        return $this->intoPageUid;
    }

    public function getAfterRecordUid(): int
    {
        return $this->afterRecordUid;
    }

    public function isAtStart(): bool
    {
        return $this->atStart;
    }

    public function getColPos(): int
    {
        return $this->colPos;
    }

    public function getContainerParentUid(): int
    {
        return $this->containerParentUid;
    }

    public function isBehindRecord(): bool
    {
        return $this->afterRecordUid > 0;
    }

    public function hasExactlyOneTarget(): bool
    {
        return ($this->intoPageUid > 0) !== ($this->afterRecordUid > 0);
    }

    public function isChangingTheColumn(): bool
    {
        return $this->colPos >= 0 || $this->containerParentUid >= 0;
    }
}
