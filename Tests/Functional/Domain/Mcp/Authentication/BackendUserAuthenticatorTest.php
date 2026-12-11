<?php

declare(strict_types=1);

namespace In2code\In2mcp\Tests\Functional\Domain\Mcp\Authentication;

use In2code\In2mcp\Domain\Mcp\Authentication\AuthenticationContext;
use In2code\In2mcp\Domain\Mcp\Authentication\BackendUserAuthenticator;
use In2code\In2mcp\Domain\Service\ApiKeyService;
use In2code\In2mcp\Exception\UserNotFoundException;
use In2code\In2mcp\Tests\Functional\Middleware\AbstractMiddlewareTestCase;
use PHPUnit\Framework\Attributes\Test;

/**
 * Every refused request ends in 401, so only the code of the logged exception tells an administrator refused by
 * the setting mcpServerAllowAdministrators apart from an editor without the group option
 */
final class BackendUserAuthenticatorTest extends AbstractMiddlewareTestCase
{
    private const ENDPOINT_URL = 'https://typo3-testing.local/typo3/mcp';
    private const ADMINISTRATOR_NOT_ALLOWED = 1797000275;
    private const GROUP_OPTION_MISSING = 1756800316;

    #[Test]
    public function administratorIsRefusedWithItsOwnCodeWhileAdministratorsAreNotAllowed(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['in2mcp']['mcpServerAllowAdministrators'] = '0';

        $this->expectException(UserNotFoundException::class);
        $this->expectExceptionCode(self::ADMINISTRATOR_NOT_ALLOWED);

        $this->authenticate('admin');
    }

    #[Test]
    public function editorWithoutGroupOptionIsRefusedWithTheCodeOfTheMissingOption(): void
    {
        $this->expectException(UserNotFoundException::class);
        $this->expectExceptionCode(self::GROUP_OPTION_MISSING);

        $this->authenticate('editor-without-mcp');
    }

    // The McpServer middleware authenticates the same way, see McpServer::process()
    private function authenticate(string $username): void
    {
        $request = $this->createBackendRequest(self::ENDPOINT_URL, 'POST', null, [])
            ->withHeader('Authorization', 'Bearer ' . $this->get(ApiKeyService::class)->createApiKey($username));
        $authenticator = $this->get(BackendUserAuthenticator::class);

        $authenticator->authenticate(
            $authenticator->prepareRequest($request, AuthenticationContext::fromRequest($request))
        );
    }
}
