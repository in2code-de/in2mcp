<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Service;

/**
 * Collects a page of results from rows that are read in batches and filtered afterwards, typically by the
 * permissions of the user.
 */
class PagedScanService
{
    private const MAXIMUM_SCANNED_ROWS = 5000;

    /**
     * The offset counts the rows, the filtered ones included, so a following call continues exactly after the last row
     * that was looked at. Only for a query that is restricted to what the user may see - otherwise the offset tells how
     * many rows were dropped.
     *
     * @param callable(int $offset): array<int, array<string, mixed>> $findBatch Reads up to $batchSize rows
     * @param callable(array<string, mixed> $row): (array<string, mixed>|null) $convert Null drops the row
     * @return array{items: list<array<string, mixed>>, nextOffset: ?int}
     */
    public function collect(
        callable $findBatch,
        callable $convert,
        int $limit,
        int $offset,
        ?int $batchSize = null
    ): array {
        $batchSize ??= $limit;
        $items = [];
        $scanLimit = $offset + self::MAXIMUM_SCANNED_ROWS;
        do {
            $batch = $findBatch($offset);
            $isLastBatch = count($batch) < $batchSize;
            foreach ($batch as $row) {
                if (count($items) === $limit) {
                    $isLastBatch = false;
                    break;
                }
                $offset++;
                $item = $convert($row);
                if ($item !== null) {
                    $items[] = $item;
                }
            }
        } while ($isLastBatch === false && count($items) < $limit && $offset < $scanLimit);

        return ['items' => $items, 'nextOffset' => $isLastBatch ? null : $offset];
    }

    /**
     * The offset counts the items, so it tells nothing about dropped rows. Every call reads from the first row on, so
     * this is for a query with few rows whose permissions can not be checked in the query.
     *
     * @param callable(int $offset): array<int, array<string, mixed>> $findBatch Reads up to $limit rows
     * @param callable(array<string, mixed> $row): (array<string, mixed>|null) $convert Null drops the row
     * @return array{items: list<array<string, mixed>>, nextOffset: ?int}
     */
    public function collectVisible(callable $findBatch, callable $convert, int $limit, int $offset): array
    {
        $end = $offset + $limit;
        $items = [];
        $rowOffset = 0;
        do {
            $batch = $findBatch($rowOffset);
            $rowOffset += count($batch);
            foreach ($batch as $row) {
                $item = count($items) > $end ? null : $convert($row);
                if ($item !== null) {
                    $items[] = $item;
                }
            }
        } while (count($batch) === $limit && count($items) <= $end);

        return [
            'items' => array_slice($items, $offset, $limit),
            'nextOffset' => count($items) > $end ? $end : null,
        ];
    }
}
