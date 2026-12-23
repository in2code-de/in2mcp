<?php

declare(strict_types=1);

namespace In2code\In2mcp\Tests\Unit\Domain\Service;

use GuzzleHttp\Psr7\Response;
use In2code\In2mcp\Domain\Model\CheckResult;
use In2code\In2mcp\Domain\Model\CheckStatus;
use In2code\In2mcp\Domain\Service\ConfigurationService;
use In2code\In2mcp\Domain\Service\EndpointCheckService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Http\RequestFactory;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class EndpointCheckServiceTest extends UnitTestCase
{
    private const HOST = 'https://www.example.org';
    private const ENDPOINT = self::HOST . '/typo3/mcp';
    private const RESOURCE_METADATA = self::ENDPOINT . '/.well-known/oauth-protected-resource';
    private const SERVER_METADATA = self::HOST . '/.well-known/oauth-authorization-server/typo3/mcp';

    #[Test]
    public function aWorkingEndpointWithOAuthIsOk(): void
    {
        $results = $this->check($this->getWorkingResponses());

        self::assertSame([CheckStatus::Ok, CheckStatus::Ok, CheckStatus::Ok], $this->getStatuses($results));
    }

    #[Test]
    public function withoutOAuthOnlyTheEndpointIsRequested(): void
    {
        $results = $this->check([self::ENDPOINT => new Response(401, ['WWW-Authenticate' => 'Bearer realm="x"'])], '0');

        self::assertSame([CheckStatus::Ok], $this->getStatuses($results));
    }

    public static function endpointStatusDataProvider(): array
    {
        return [
            'address is refused' => [403, CheckStatus::Warning, 'mcpServerAllowedIps'],
            'too many requests' => [429, CheckStatus::Warning, 'again later'],
            'no endpoint' => [404, CheckStatus::Error, '404'],
            'answered by something else' => [200, CheckStatus::Error, '200'],
            'server error' => [500, CheckStatus::Error, 'log'],
        ];
    }

    #[Test]
    #[DataProvider('endpointStatusDataProvider')]
    public function theStatusOfTheEndpointIsExplained(int $statusCode, CheckStatus $status, string $message): void
    {
        $results = $this->check([self::ENDPOINT => new Response($statusCode)], '0');

        self::assertSame([$status], $this->getStatuses($results));
        self::assertStringContainsString($message, $results[0]->message);
    }

    #[Test]
    public function aHostThatIsNotReachableIsAnError(): void
    {
        $results = $this->check([], '0');

        self::assertSame([CheckStatus::Error], $this->getStatuses($results));
        self::assertStringContainsString('Connection refused', $results[0]->message);
    }

    #[Test]
    public function aBlockedWellKnownPathIsAnError(): void
    {
        $results = $this->check([self::SERVER_METADATA => new Response(404)] + $this->getWorkingResponses());

        self::assertSame([CheckStatus::Ok, CheckStatus::Ok, CheckStatus::Error], $this->getStatuses($results));
        self::assertStringContainsString('/.well-known/', $results[2]->message);
    }

    #[Test]
    public function metadataWithAnotherHostPointsToTheProxy(): void
    {
        $metadata = new Response(200, [], '{"resource": "http://10.0.0.5/typo3/mcp"}');

        $results = $this->check([self::RESOURCE_METADATA => $metadata] + $this->getWorkingResponses());

        self::assertSame(CheckStatus::Error, $results[1]->status);
        self::assertStringContainsString('http://10.0.0.5/typo3/mcp', $results[1]->message);
        self::assertStringContainsString('reverseProxySSL', $results[1]->message);
    }

    #[Test]
    public function unencryptedHttpIsAWarning(): void
    {
        $response = new Response(401);

        $results = $this->check(['http://www.example.org/typo3/mcp' => $response], '0', 'http://www.example.org/');

        self::assertSame([CheckStatus::Warning, CheckStatus::Ok], $this->getStatuses($results));
    }

    /**
     * @return array<string, ResponseInterface>
     */
    private function getWorkingResponses(): array
    {
        return [
            self::ENDPOINT => new Response(401),
            self::RESOURCE_METADATA => new Response(200, [], (string)json_encode(['resource' => self::ENDPOINT])),
            self::SERVER_METADATA => new Response(200, [], (string)json_encode(['issuer' => self::ENDPOINT])),
        ];
    }

    /**
     * @param array<string, ResponseInterface> $responses
     * @return list<CheckResult>
     */
    private function check(array $responses, string $oauth = '1', string $url = self::HOST): array
    {
        $GLOBALS['TYPO3_CONF_VARS']['BE']['entryPoint'] = '/typo3';
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['in2mcp'] = ['mcpServerPath' => 'mcp', 'oauth' => $oauth];
        $requestFactory = self::createStub(RequestFactory::class);
        $requestFactory->method('request')->willReturnCallback(
            static fn (string $uri): ResponseInterface => $responses[$uri]
                ?? throw new RuntimeException('Connection refused', 1)
        );
        $configurationService = new ConfigurationService(new ExtensionConfiguration());

        return (new EndpointCheckService($requestFactory, $configurationService))->check($url);
    }

    /**
     * @param list<CheckResult> $results
     * @return list<CheckStatus>
     */
    private function getStatuses(array $results): array
    {
        return array_map(static fn (CheckResult $result): CheckStatus => $result->status, $results);
    }
}
