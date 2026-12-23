<?php

declare(strict_types=1);

namespace In2code\In2mcp\Tests\Functional\Middleware;

use In2code\In2mcp\Domain\Model\AccessScope;
use In2code\In2mcp\Domain\Repository\OAuthClientRepository;
use In2code\In2mcp\Domain\Repository\OAuthGrantRepository;
use In2code\In2mcp\Domain\Service\ApiKeyService;
use In2code\In2mcp\Domain\Service\OAuthTokenService;
use In2code\In2mcp\Middleware\McpServer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Cache\CacheManager;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\StreamFactory;

final class McpServerTest extends AbstractMiddlewareTestCase
{
    private const ENDPOINT_URL = 'https://typo3-testing.local/typo3/mcp';
    private const PROTOCOL_VERSION = '2025-06-18';
    private const STATELESS_PROTOCOL_VERSION = '2026-07-28';
    // RequestMeta of mcp/sdk moved from Mcp\Server\Stateless (0.9) to Mcp\Schema (0.10)
    private const META_PROTOCOL_VERSION = 'io.modelcontextprotocol/protocolVersion';
    private const META_CLIENT_CAPABILITIES = 'io.modelcontextprotocol/clientCapabilities';
    private const META_CLIENT_INFO = 'io.modelcontextprotocol/clientInfo';
    private const SESSION_HEADER = 'Mcp-Session-Id';
    private const REGISTERED_TOOLS = 40;
    private const RATE_LIMITED_ADDRESS = '203.0.113.20';
    private const FAILED_AUTHENTICATIONS_LIMIT = 3;
    private const RATE_LIMITER_CACHE = 'ratelimiter';

    #[Test]
    public function administratorListsEveryToolWithItsAnnotations(): void
    {
        $sessionId = $this->initialize($this->createApiKey('admin'));

        $result = $this->send($this->createApiKey('admin'), 'tools/list', [], $sessionId);

        self::assertCount(self::REGISTERED_TOOLS, $result['result']['tools']);
        $tools = array_column($result['result']['tools'], null, 'name');
        self::assertTrue($tools['get_page_tree']['annotations']['readOnlyHint']);
        self::assertTrue($tools['delete_record']['annotations']['destructiveHint']);
        self::assertFalse($tools['copy_record']['annotations']['destructiveHint']);
        self::assertFalse($tools['restore_record']['annotations']['destructiveHint']);
        self::assertFalse($tools['send_to_stage']['annotations']['destructiveHint']);
        self::assertTrue($tools['publish_workspace_changes']['annotations']['destructiveHint']);
        self::assertTrue($tools['get_workspace_changes']['annotations']['readOnlyHint']);
        self::assertFalse($tools['create_preview_link']['annotations']['readOnlyHint']);
        self::assertTrue($tools['add_file_from_url']['annotations']['openWorldHint']);
    }

    #[Test]
    public function editorWithMcpAccessRunsAToolAsItself(): void
    {
        $apiKey = $this->createApiKey('editor');
        $sessionId = $this->initialize($apiKey);

        $result = $this->send(
            $apiKey,
            'tools/call',
            ['name' => 'get_backend_user', 'arguments' => (object)[]],
            $sessionId
        );

        self::assertFalse($result['result']['isError'] ?? false);
        self::assertSame('editor', $result['result']['structuredContent']['username']);
    }

    #[Test]
    public function refusedToolCallBecomesAnErrorResultWithAClientMessage(): void
    {
        $apiKey = $this->createApiKey('editor');
        $sessionId = $this->initialize($apiKey);

        $result = $this->send(
            $apiKey,
            'tools/call',
            ['name' => 'get_page', 'arguments' => ['pageUid' => 4]],
            $sessionId
        );

        self::assertTrue($result['result']['isError']);
        self::assertStringContainsString('not allowed to see it', $result['result']['content'][0]['text']);
    }

    #[Test]
    public function clientWithoutHandshakeListsTheTools(): void
    {
        $response = $this->process($this->createStatelessRequest($this->createApiKey('admin'), 'tools/list'));

        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertCount(self::REGISTERED_TOOLS, $this->decode($response)['result']['tools']);
    }

    #[Test]
    public function clientWithoutHandshakeRunsAToolAsTheUserOfTheApiKey(): void
    {
        $response = $this->process($this->createStatelessRequest(
            $this->createApiKey('editor'),
            'tools/call',
            ['name' => 'get_backend_user', 'arguments' => (object)[]]
        ));

        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame('editor', $this->decode($response)['result']['structuredContent']['username']);
    }

    #[Test]
    public function clientWithoutHandshakeIsRefusedWithoutApiKey(): void
    {
        $response = $this->process($this->createStatelessRequest('', 'tools/list'));

        self::assertSame(401, $response->getStatusCode());
    }

    #[Test]
    public function editorWithoutMcpAccessIsRefused(): void
    {
        $response = $this->process($this->createRequest($this->createApiKey('editor-without-mcp'), 'initialize'));

        self::assertSame(401, $response->getStatusCode());
    }

    #[Test]
    public function wrongApiKeyIsRefused(): void
    {
        $apiKey = $this->createApiKey('admin');
        $wrongApiKey = substr($apiKey, 0, -4) . 'xxxx';

        self::assertSame(401, $this->process($this->createRequest($wrongApiKey, 'initialize'))->getStatusCode());
    }

    #[Test]
    public function malformedApiKeyIsRefused(): void
    {
        self::assertSame(401, $this->process($this->createRequest('too-short', 'initialize'))->getStatusCode());
    }

    #[Test]
    public function requestWithoutApiKeyIsRefused(): void
    {
        self::assertSame(401, $this->process($this->createRequest('', 'initialize'))->getStatusCode());
    }

    #[Test]
    public function revokedApiKeyIsRefused(): void
    {
        $apiKey = $this->createApiKey('admin');
        $this->get(ApiKeyService::class)->revokeApiKey('admin');

        self::assertSame(401, $this->process($this->createRequest($apiKey, 'initialize'))->getStatusCode());
    }

    #[Test]
    public function editorIsRefusedWhileTheBackendIsLockedToAdministrators(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['BE']['adminOnly'] = 1;

        $response = $this->process($this->createRequest($this->createApiKey('editor'), 'initialize'));

        self::assertSame(401, $response->getStatusCode());
    }

    #[Test]
    public function administratorIsAcceptedWhileTheBackendIsLockedToAdministrators(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['BE']['adminOnly'] = 1;

        self::assertNotSame('', $this->initialize($this->createApiKey('admin')));
    }

    #[Test]
    public function administratorIsRefusedWhileAdministratorsAreNotAllowed(): void
    {
        $this->denyAdministrators();

        $response = $this->process($this->createRequest($this->createApiKey('admin'), 'initialize'));

        self::assertSame(401, $response->getStatusCode());
    }

    // The setting is read in every request, not only in the handshake
    #[Test]
    public function sessionOfAnAdministratorEndsWhenAdministratorsAreNoLongerAllowed(): void
    {
        $apiKey = $this->createApiKey('admin');
        $sessionId = $this->initialize($apiKey);
        $this->denyAdministrators();

        $response = $this->process($this->createRequest($apiKey, 'tools/list', [], $sessionId));

        self::assertSame(401, $response->getStatusCode());
    }

    #[Test]
    public function apiKeyOfARefusedAdministratorIsKeptAndWorksOnceAdministratorsAreAllowed(): void
    {
        $apiKey = $this->createApiKey('admin');
        $this->denyAdministrators();
        self::assertSame(401, $this->listTools($apiKey)->getStatusCode());

        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['in2mcp']['mcpServerAllowAdministrators'] = '1';

        self::assertSame(200, $this->listTools($apiKey)->getStatusCode());
    }

    #[Test]
    public function administratorInAGroupWithMcpAccessIsRefusedWhileAdministratorsAreNotAllowed(): void
    {
        $this->getConnectionPool()->getConnectionForTable('be_users')
            ->update('be_users', ['usergroup' => '1'], ['uid' => self::ADMIN]);
        $this->denyAdministrators();

        self::assertSame(401, $this->listTools($this->createApiKey('admin'))->getStatusCode());
    }

    #[Test]
    public function editorWithMcpAccessIsAcceptedWhileAdministratorsAreNotAllowed(): void
    {
        $this->denyAdministrators();

        self::assertNotSame('', $this->initialize($this->createApiKey('editor')));
    }

    #[Test]
    public function tooManyFailedAuthenticationsBlockEvenAValidApiKey(): void
    {
        $this->limitFailedAuthentications();
        $apiKey = $this->createApiKey('admin');
        for ($attempt = 0; $attempt < self::FAILED_AUTHENTICATIONS_LIMIT; $attempt++) {
            self::assertSame(401, $this->process($this->createRequest('too-short', 'initialize'))->getStatusCode());
        }

        $response = $this->process($this->createRequest($apiKey, 'initialize'));

        self::assertSame(429, $response->getStatusCode());
    }

    #[Test]
    public function successfulAuthenticationResetsTheCountOfFailures(): void
    {
        $this->limitFailedAuthentications();
        $apiKey = $this->createApiKey('admin');
        for ($attempt = 1; $attempt < self::FAILED_AUTHENTICATIONS_LIMIT; $attempt++) {
            $this->process($this->createRequest('too-short', 'initialize'));
        }
        $this->initialize($apiKey);

        for ($attempt = 1; $attempt < self::FAILED_AUTHENTICATIONS_LIMIT; $attempt++) {
            self::assertSame(401, $this->process($this->createRequest('too-short', 'initialize'))->getStatusCode());
        }
        self::assertNotSame('', $this->initialize($apiKey));
    }

    #[Test]
    public function clientAddressOutsideOfTheAllowedAddressesIsRefused(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['in2mcp']['mcpServerAllowedIps'] = '198.51.100.0/24';

        $response = $this->process($this->createRequest($this->createApiKey('admin'), 'initialize'));

        self::assertSame(403, $response->getStatusCode());
    }

    #[Test]
    public function clientAddressInsideOfTheAllowedAddressesIsAccepted(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['in2mcp']['mcpServerAllowedIps'] = '192.0.2.0/24';

        self::assertNotSame('', $this->initialize($this->createApiKey('admin')));
    }

    #[Test]
    public function switchedOffServerLeavesTheRequestToTheBackend(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['in2mcp']['mcpServer'] = '0';

        $response = $this->process($this->createRequest($this->createApiKey('admin'), 'initialize'));

        self::assertSame(self::NOT_HANDLED_STATUS, $response->getStatusCode());
    }

    #[Test]
    public function accessTokenRunsAToolAsTheUserOfItsGrant(): void
    {
        $this->enableOAuth();

        $response = $this->process($this->createStatelessRequest(
            $this->issueAccessToken(self::EDITOR, AccessScope::Write),
            'tools/call',
            ['name' => 'get_backend_user', 'arguments' => (object)[]]
        ));

        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        self::assertSame('editor', $this->decode($response)['result']['structuredContent']['username']);
    }

    #[Test]
    public function accessTokenWithWriteAccessListsEveryTool(): void
    {
        $this->enableOAuth();

        $response = $this->listTools($this->issueAccessToken(self::ADMIN, AccessScope::Write));

        self::assertCount(self::REGISTERED_TOOLS, $this->decode($response)['result']['tools']);
    }

    #[Test]
    public function accessTokenWithReadAccessListsReadOnlyToolsOnly(): void
    {
        $this->enableOAuth();

        $response = $this->listTools($this->issueAccessToken(self::ADMIN, AccessScope::Read));

        $tools = $this->decode($response)['result']['tools'];
        self::assertNotSame([], $tools);
        self::assertLessThan(self::REGISTERED_TOOLS, count($tools));
        foreach ($tools as $tool) {
            self::assertTrue($tool['annotations']['readOnlyHint'], $tool['name'] . ' is not read only');
        }
    }

    #[Test]
    public function accessTokenWithReadAccessCanNotCallAWritingTool(): void
    {
        $this->enableOAuth();

        $response = $this->process($this->createStatelessRequest(
            $this->issueAccessToken(self::ADMIN, AccessScope::Read),
            'tools/call',
            ['name' => 'clear_cache', 'arguments' => (object)[]]
        ));

        $result = $this->decode($response);
        self::assertTrue(isset($result['error']) || ($result['result']['isError'] ?? false));
    }

    #[Test]
    public function accessTokenIsRefusedWhileOAuthIsSwitchedOff(): void
    {
        $accessToken = $this->issueAccessToken(self::ADMIN, AccessScope::Write);

        self::assertSame(401, $this->listTools($accessToken)->getStatusCode());
    }

    #[Test]
    public function accessTokenOfAnotherEndpointIsRefused(): void
    {
        $this->enableOAuth();
        $this->createOAuthClient('client');
        $accessToken = $this->get(OAuthTokenService::class)->issue(
            self::ADMIN,
            'client',
            AccessScope::Write->value,
            'https://other.example.org/typo3/mcp'
        )->getAccessToken();

        self::assertSame(401, $this->listTools($accessToken)->getStatusCode());
    }

    #[Test]
    public function expiredAccessTokenIsRefused(): void
    {
        $this->enableOAuth();
        $accessToken = $this->issueAccessToken(self::ADMIN, AccessScope::Write);
        $this->get(ConnectionPool::class)
            ->getConnectionForTable(OAuthGrantRepository::TABLE_NAME)
            ->update(
                OAuthGrantRepository::TABLE_NAME,
                ['access_token_expires' => time() - 1],
                ['be_user' => self::ADMIN]
            );

        self::assertSame(401, $this->listTools($accessToken)->getStatusCode());
    }

    #[Test]
    public function accessTokenOfADeletedClientIsRefused(): void
    {
        $this->enableOAuth();
        $accessToken = $this->issueAccessToken(self::ADMIN, AccessScope::Write);
        $this->get(ConnectionPool::class)
            ->getConnectionForTable(OAuthClientRepository::TABLE_NAME)
            ->delete(OAuthClientRepository::TABLE_NAME, ['client_id' => 'client']);

        self::assertSame(401, $this->listTools($accessToken)->getStatusCode());
    }

    #[Test]
    public function unknownAccessTokenIsRefused(): void
    {
        $this->enableOAuth();
        $accessToken = OAuthTokenService::ACCESS_TOKEN_PREFIX . str_repeat('a', 64);

        self::assertSame(401, $this->listTools($accessToken)->getStatusCode());
    }

    #[Test]
    public function accessTokenOfEditorWithoutMcpAccessIsRefused(): void
    {
        $this->enableOAuth();
        $accessToken = $this->issueAccessToken(self::EDITOR_WITHOUT_MCP, AccessScope::Write);

        self::assertSame(401, $this->listTools($accessToken)->getStatusCode());
    }

    #[Test]
    public function accessTokenOfAdministratorIsRefusedWhileAdministratorsAreNotAllowed(): void
    {
        $this->enableOAuth();
        $this->denyAdministrators();
        $accessToken = $this->issueAccessToken(self::ADMIN, AccessScope::Write);

        self::assertSame(401, $this->listTools($accessToken)->getStatusCode());
    }

    #[Test]
    public function apiKeyIsRefusedWhileApiKeysAreSwitchedOff(): void
    {
        $apiKey = $this->createApiKey('admin');
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['in2mcp']['apiKeyAuthentication'] = '0';

        self::assertSame(401, $this->listTools($apiKey)->getStatusCode());
    }

    // TYPO3 fills a missing setting from ext_conf_template.txt like an update from 5.x does - api keys are off then
    #[Test]
    public function apiKeyIsRefusedWhileTheSettingWasNeverSaved(): void
    {
        $apiKey = $this->createApiKey('admin');
        unset($GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['in2mcp']['apiKeyAuthentication']);

        self::assertSame(401, $this->listTools($apiKey)->getStatusCode());
    }

    #[Test]
    public function accessTokenIsAcceptedWhileApiKeysAreSwitchedOff(): void
    {
        $this->enableOAuth();
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['in2mcp']['apiKeyAuthentication'] = '0';
        $accessToken = $this->issueAccessToken(self::ADMIN, AccessScope::Write);

        self::assertSame(200, $this->listTools($accessToken)->getStatusCode());
    }

    #[Test]
    public function promptsAreListedWithoutTheWorkspacePromptWhenWorkspacesAreMissing(): void
    {
        $apiKey = $this->createApiKey('editor');
        $sessionId = $this->initialize($apiKey);

        $result = $this->send($apiKey, 'prompts/list', [], $sessionId);

        $names = array_column($result['result']['prompts'], 'name');
        sort($names);
        self::assertSame(['audit_page_seo', 'check_translation_status', 'create_page_like'], $names);
    }

    #[Test]
    public function promptWritesTheInstructionWithItsArguments(): void
    {
        $apiKey = $this->createApiKey('editor');
        $sessionId = $this->initialize($apiKey);

        $result = $this->send(
            $apiKey,
            'prompts/get',
            ['name' => 'audit_page_seo', 'arguments' => ['pageUid' => '2', 'languageId' => '1']],
            $sessionId
        );

        $message = $result['result']['messages'][0];
        self::assertSame('user', $message['role']);
        self::assertStringContainsString('page 2 in the language 1', $message['content']['text']);
    }

    public static function invalidPromptArgumentsDataProvider(): array
    {
        return [
            'no number' => [['pageUid' => 'two'], 'has to be a number'],
            'missing required argument' => [[], 'Required argument "pageUid" is missing'],
        ];
    }

    /**
     * @param array<string, string> $arguments
     */
    #[Test]
    #[DataProvider('invalidPromptArgumentsDataProvider')]
    public function promptWithInvalidArgumentsAnswersWithTheReason(array $arguments, string $reason): void
    {
        $apiKey = $this->createApiKey('editor');
        $sessionId = $this->initialize($apiKey);

        $result = $this->send(
            $apiKey,
            'prompts/get',
            ['name' => 'audit_page_seo', 'arguments' => (object)$arguments],
            $sessionId
        );

        self::assertStringContainsString($reason, $result['error']['message']);
    }

    #[Test]
    public function resourcesAndResourceTemplatesAreListed(): void
    {
        $apiKey = $this->createApiKey('editor');
        $sessionId = $this->initialize($apiKey);

        $resources = $this->send($apiKey, 'resources/list', [], $sessionId)['result']['resources'];
        $templates = $this->send($apiKey, 'resources/templates/list', [], $sessionId)['result']['resourceTemplates'];

        self::assertSame(['typo3://user'], array_column($resources, 'uri'));
        $uriTemplates = array_column($templates, 'uriTemplate');
        sort($uriTemplates);
        self::assertSame(['typo3://page/{pageUid}', 'typo3://schema/{table}'], $uriTemplates);
    }

    #[Test]
    public function pageResourceReturnsWhatTheToolReturns(): void
    {
        $apiKey = $this->createApiKey('editor');
        $sessionId = $this->initialize($apiKey);

        $resource = $this->send($apiKey, 'resources/read', ['uri' => 'typo3://page/2'], $sessionId);
        $tool = $this->send($apiKey, 'tools/call', ['name' => 'get_page', 'arguments' => ['pageUid' => 2]], $sessionId);

        $contents = $resource['result']['contents'][0];
        self::assertSame('application/json', $contents['mimeType']);
        self::assertSame($tool['result']['structuredContent'], json_decode($contents['text'], true));
    }

    #[Test]
    public function userResourceDescribesTheUserOfTheConnection(): void
    {
        $apiKey = $this->createApiKey('editor');
        $sessionId = $this->initialize($apiKey);

        $result = $this->send($apiKey, 'resources/read', ['uri' => 'typo3://user'], $sessionId);

        self::assertSame('editor', json_decode($result['result']['contents'][0]['text'], true)['username']);
    }

    #[Test]
    public function pageResourceRefusesAPageOutsideOfTheMount(): void
    {
        $apiKey = $this->createApiKey('editor');
        $sessionId = $this->initialize($apiKey);

        $result = $this->send($apiKey, 'resources/read', ['uri' => 'typo3://page/4'], $sessionId);

        self::assertArrayNotHasKey('result', $result);
        self::assertStringContainsString('not allowed to see it', $result['error']['message']);
    }

    #[Test]
    public function schemaResourceRefusesADeniedTable(): void
    {
        $apiKey = $this->createApiKey('admin');
        $sessionId = $this->initialize($apiKey);

        $result = $this->send($apiKey, 'resources/read', ['uri' => 'typo3://schema/be_users'], $sessionId);

        self::assertArrayNotHasKey('result', $result);
        self::assertStringContainsString('never accessible through MCP', $result['error']['message']);
    }

    #[Test]
    public function accessTokenWithReadAccessGetsPromptsAndResources(): void
    {
        $this->enableOAuth();
        $token = $this->issueAccessToken(self::ADMIN, AccessScope::Read);

        $prompts = $this->decode($this->process($this->createStatelessRequest($token, 'prompts/list')));
        $resource = $this->decode($this->process(
            $this->createStatelessRequest($token, 'resources/read', ['uri' => 'typo3://user'])
        ));

        self::assertNotSame([], $prompts['result']['prompts']);
        self::assertSame('admin', json_decode($resource['result']['contents'][0]['text'], true)['username']);
    }

    private function listTools(string $credential): ResponseInterface
    {
        return $this->process($this->createStatelessRequest($credential, 'tools/list'));
    }

    private function enableOAuth(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['in2mcp']['oauth'] = '1';
    }

    private function denyAdministrators(): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['in2mcp']['mcpServerAllowAdministrators'] = '0';
    }

    private function issueAccessToken(int $userUid, AccessScope $scope): string
    {
        $this->createOAuthClient('client');
        return $this->get(OAuthTokenService::class)->issue(
            $userUid,
            'client',
            AccessScope::toScopeString(AccessScope::fromScopeString($scope->value)),
            self::ENDPOINT_URL
        )->getAccessToken();
    }

    // The counter lives in a cache of the test instance, which outlasts a single test and even a test run
    private function limitFailedAuthentications(): void
    {
        $this->get(CacheManager::class)->getCache(self::RATE_LIMITER_CACHE)->flush();
        $this->clientAddress = self::RATE_LIMITED_ADDRESS;
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['rateLimiter']['in2mcp'] = [
            'limit' => self::FAILED_AUTHENTICATIONS_LIMIT,
        ];
    }

    private function createApiKey(string $username): string
    {
        return $this->get(ApiKeyService::class)->createApiKey($username);
    }

    private function initialize(string $apiKey): string
    {
        $response = $this->process($this->createRequest($apiKey, 'initialize', [
            'protocolVersion' => self::PROTOCOL_VERSION,
            'capabilities' => [],
            'clientInfo' => ['name' => 'functional-test', 'version' => '1.0'],
        ]));
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());

        $sessionId = $response->getHeaderLine(self::SESSION_HEADER);
        self::assertNotSame('', $sessionId);
        $this->process($this->createRequest($apiKey, 'notifications/initialized', [], $sessionId, false));
        return $sessionId;
    }

    /**
     * @param array<string, mixed> $parameters
     * @return array<string, mixed>
     */
    private function send(string $apiKey, string $method, array $parameters, string $sessionId): array
    {
        $response = $this->process($this->createRequest($apiKey, $method, $parameters, $sessionId));
        self::assertSame(200, $response->getStatusCode(), (string)$response->getBody());
        return $this->decode($response);
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(ResponseInterface $response): array
    {
        $body = (string)$response->getBody();
        if (str_contains($response->getHeaderLine('Content-Type'), 'text/event-stream')) {
            preg_match('~^data: (.+)$~m', $body, $matches);
            $body = $matches[1] ?? '';
        }
        return json_decode($body, true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function createRequest(
        string $apiKey,
        string $method,
        array $parameters = [],
        string $sessionId = '',
        bool $hasIdentifier = true
    ): ServerRequestInterface {
        $message = ['jsonrpc' => '2.0', 'method' => $method, 'params' => (object)$parameters];
        if ($hasIdentifier) {
            $message['id'] = 1;
        }

        $request = $this->createBackendRequest(
            self::ENDPOINT_URL,
            'POST',
            (new StreamFactory())->createStream(json_encode($message, JSON_THROW_ON_ERROR)),
            [
                'Content-Type' => 'application/json',
                'Accept' => 'application/json, text/event-stream',
                'MCP-Protocol-Version' => self::PROTOCOL_VERSION,
            ]
        );
        if ($apiKey !== '') {
            $request = $request->withHeader('Authorization', 'Bearer ' . $apiKey);
        }
        if ($sessionId !== '') {
            $request = $request->withHeader(self::SESSION_HEADER, $sessionId);
        }
        return $request;
    }

    /**
     * A client of the revision without handshake names the revision in every request instead of a session
     *
     * @param array<string, mixed> $parameters
     */
    private function createStatelessRequest(
        string $apiKey,
        string $method,
        array $parameters = []
    ): ServerRequestInterface {
        $parameters['_meta'] = [
            self::META_PROTOCOL_VERSION => self::STATELESS_PROTOCOL_VERSION,
            self::META_CLIENT_CAPABILITIES => (object)[],
            self::META_CLIENT_INFO => ['name' => 'functional-test', 'version' => '1.0'],
        ];
        $message = ['jsonrpc' => '2.0', 'id' => 1, 'method' => $method, 'params' => $parameters];

        $request = $this->createRequest($apiKey, $method)
            ->withBody((new StreamFactory())->createStream(json_encode($message, JSON_THROW_ON_ERROR)))
            ->withHeader('MCP-Protocol-Version', self::STATELESS_PROTOCOL_VERSION)
            ->withHeader('Mcp-Method', $method);
        $name = $parameters['name'] ?? $parameters['uri'] ?? null;
        if (is_string($name)) {
            $request = $request->withHeader('Mcp-Name', $name);
        }
        return $request;
    }

    private function process(ServerRequestInterface $request): ResponseInterface
    {
        return $this->processWith($this->get(McpServer::class), $request);
    }
}
