<?php

declare(strict_types=1);

namespace In2code\In2mcp\Tests\Functional\Middleware;

use In2code\In2mcp\Domain\Service\ApiKeyService;
use In2code\In2mcp\Middleware\McpServer;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Http\StreamFactory;

/**
 * An installation updated from a version without the setting mcpServerAllowAdministrators has never saved it, so
 * TYPO3 fills it from ext_conf_template.txt. TYPO3 writes that into the configuration of the instance, which every
 * test of a test case shares - so this case has an instance of its own instead of removing the setting in a test.
 */
final class McpServerAdministratorDefaultTest extends AbstractMiddlewareTestCase
{
    private const ENDPOINT_URL = 'https://typo3-testing.local/typo3/mcp';

    protected function setUp(): void
    {
        unset($this->configurationToUseInTestInstance['EXTENSIONS']['in2mcp']['mcpServerAllowAdministrators']);
        parent::setUp();
    }

    #[Test]
    public function administratorIsRefusedWhileTheSettingWasNeverSaved(): void
    {
        $request = $this->createBackendRequest(
            self::ENDPOINT_URL,
            'POST',
            (new StreamFactory())->createStream('{"jsonrpc":"2.0","id":1,"method":"initialize","params":{}}'),
            ['Content-Type' => 'application/json', 'Accept' => 'application/json, text/event-stream']
        )->withHeader('Authorization', 'Bearer ' . $this->get(ApiKeyService::class)->createApiKey('admin'));

        $response = $this->processWith($this->get(McpServer::class), $request);

        $configuration = $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['in2mcp'];
        self::assertSame('0', $configuration['mcpServerAllowAdministrators'] ?? null);
        self::assertSame(401, $response->getStatusCode());
    }
}
