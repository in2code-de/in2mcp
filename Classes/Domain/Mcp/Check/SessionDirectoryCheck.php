<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Mcp\Check;

use In2code\In2mcp\Domain\Mcp\ServerFactory;
use In2code\In2mcp\Domain\Model\CheckResult;
use In2code\In2mcp\Domain\Model\CheckStatus;
use TYPO3\CMS\Core\Core\Environment;

/**
 * Without this directory every request after the handshake of a client fails
 */
readonly class SessionDirectoryCheck implements CheckInterface
{
    private const TITLE = 'Sessions';

    public function check(): CheckResult
    {
        $directory = Environment::getVarPath() . '/' . ServerFactory::SESSION_DIRECTORY;
        $existingDirectory = $directory;
        while (file_exists($existingDirectory) === false && dirname($existingDirectory) !== $existingDirectory) {
            $existingDirectory = dirname($existingDirectory);
        }
        return is_dir($existingDirectory) && is_writable($existingDirectory)
            ? new CheckResult(
                CheckStatus::Ok,
                self::TITLE,
                $directory . ' is writable for the user of this command, the web server needs that as well'
            )
            : new CheckResult(
                CheckStatus::Error,
                self::TITLE,
                $existingDirectory . ' is not writable for the user of this command. MCP sessions are stored in '
                . $directory . ', the web server has to be able to write there.'
            );
    }
}
