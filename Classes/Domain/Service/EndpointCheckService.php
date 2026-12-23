<?php

declare(strict_types=1);

namespace In2code\In2mcp\Domain\Service;

use In2code\In2mcp\Domain\Model\CheckResult;
use In2code\In2mcp\Domain\Model\CheckStatus;
use Psr\Http\Message\ResponseInterface;
use Throwable;
use TYPO3\CMS\Core\Http\RequestFactory;

/**
 * Asks the endpoint like a client without credential does. The url comes from the person at the command line and never
 * from a client, so a local address is allowed here.
 */
readonly class EndpointCheckService
{
    private const ENDPOINT = 'Request to the endpoint';
    private const TIMEOUT = 10;
    private const HTTPS = 'https://';
    private const REQUEST = '{"jsonrpc":"2.0","id":1,"method":"tools/list"}';

    public function __construct(
        private RequestFactory $requestFactory,
        private ConfigurationService $configurationService,
    ) {
    }

    /**
     * @param string $url Scheme and host of the installation
     * @return list<CheckResult>
     */
    public function check(string $url): array
    {
        $host = rtrim($url, '/');
        $endpoint = $host . $this->configurationService->getMcpServerPath();

        $results = [];
        if (str_starts_with(strtolower($host), self::HTTPS) === false) {
            $results[] = new CheckResult(
                CheckStatus::Warning,
                'Encryption',
                'The url is no https url, credentials would be sent unencrypted and most clients refuse it'
            );
        }
        $results[] = $this->checkEndpoint($endpoint);
        if ($this->configurationService->isOAuthActivated()) {
            $results[] = $this->checkMetadata(
                'OAuth resource metadata',
                $host . $this->configurationService->getProtectedResourceMetadataPath(),
                'resource',
                $endpoint
            );
            $results[] = $this->checkMetadata(
                'OAuth server metadata',
                $host . $this->configurationService->getAuthorizationServerMetadataPath(),
                'issuer',
                $endpoint
            );
        }
        return $results;
    }

    private function checkEndpoint(string $endpoint): CheckResult
    {
        try {
            $statusCode = $this->request($endpoint, 'POST', [
                'headers' => [
                    'Content-Type' => 'application/json',
                    'Accept' => 'application/json, text/event-stream',
                ],
                'body' => self::REQUEST,
            ])->getStatusCode();
        } catch (Throwable $exception) {
            return $this->getUnreachableResult(self::ENDPOINT, $endpoint, $exception);
        }

        [$status, $message] = match (true) {
            $statusCode === 401 => [CheckStatus::Ok, 'answers and asks for a credential'],
            $statusCode === 403 => [
                CheckStatus::Warning,
                'refuses the address of this server. That is fine when only other addresses may connect, otherwise check'
                . ' "mcpServerAllowedIps", [BE][IPmaskList] and the web server.',
            ],
            $statusCode === 429 => [
                CheckStatus::Warning,
                'counted too many failed authentications from the address of this server, try it again later',
            ],
            $statusCode >= 500 => [
                CheckStatus::Error,
                'answers with status ' . $statusCode . ', look into the log of TYPO3 and check [SYS][trustedHostsPattern]',
            ],
            default => [
                CheckStatus::Error,
                'answers with status ' . $statusCode . ' instead of 401, so in2mcp did not get the request. Check'
                . ' "mcpServer", "mcpServerPath", the url and the rewrite rules of the web server.',
            ],
        };
        return new CheckResult($status, self::ENDPOINT, $endpoint . ' ' . $message);
    }

    private function checkMetadata(string $title, string $url, string $key, string $expectedValue): CheckResult
    {
        try {
            $response = $this->request($url, 'GET');
        } catch (Throwable $exception) {
            return $this->getUnreachableResult($title, $url, $exception);
        }

        $metadata = json_decode((string)$response->getBody(), true);
        $value = is_array($metadata) && is_string($metadata[$key] ?? null) ? $metadata[$key] : '';
        return match (true) {
            $response->getStatusCode() === 403 => new CheckResult(
                CheckStatus::Warning,
                $title,
                $url . ' refuses the address of this server, so it could not be checked'
            ),
            $response->getStatusCode() !== 200 || $value === '' => new CheckResult(
                CheckStatus::Error,
                $title,
                $url . ' does not return the metadata (status ' . $response->getStatusCode() . '), clients can not'
                . ' start the login. The web server has to pass paths with /.well-known/ on to TYPO3.'
            ),
            $value !== $expectedValue => new CheckResult(
                CheckStatus::Error,
                $title,
                $url . ' names ' . $value . ' instead of ' . $expectedValue . ', clients refuse that. Behind a proxy'
                . ' check [SYS][reverseProxyIP], [SYS][reverseProxySSL] and [SYS][reverseProxyHeaderMultiValue].'
            ),
            default => new CheckResult(CheckStatus::Ok, $title, $url . ' is correct'),
        };
    }

    /**
     * @param array<string, mixed> $options
     * @throws Throwable
     */
    private function request(string $url, string $method, array $options = []): ResponseInterface
    {
        return $this->requestFactory->request($url, $method, $options + [
            'allow_redirects' => false,
            'http_errors' => false,
            'timeout' => self::TIMEOUT,
        ]);
    }

    private function getUnreachableResult(string $title, string $url, Throwable $exception): CheckResult
    {
        return new CheckResult(
            CheckStatus::Error,
            $title,
            $url . ' is not reachable from this server: ' . $exception->getMessage()
        );
    }
}
