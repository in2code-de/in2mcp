<?php

declare(strict_types=1);

namespace In2code\In2mcp\Tests\Unit\Fixtures;

use TYPO3\CMS\Core\Cache\Backend\TransientMemoryBackend;
use TYPO3\CMS\Core\Cache\Frontend\VariableFrontend;
use TYPO3\CMS\Core\Information\Typo3Version;

final class MemoryCache
{
    private const VERSION_WITHOUT_BACKEND_CONTEXT = 14;
    private const CONTEXT = 'Testing';

    public static function create(string $identifier): VariableFrontend
    {
        return new VariableFrontend($identifier, self::createBackend());
    }

    private static function createBackend(): TransientMemoryBackend
    {
        $arguments = [];
        if ((new Typo3Version())->getMajorVersion() < self::VERSION_WITHOUT_BACKEND_CONTEXT) {
            // TYPO3 13 requires the application context as first argument, TYPO3 14 removed it
            $arguments = [self::CONTEXT];
        }
        return new TransientMemoryBackend(...$arguments);
    }
}
