<?php

declare(strict_types=1);

namespace In2code\In2mcp\Tests\Unit\Domain\Service;

use In2code\In2mcp\Domain\Service\ConfigurationService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\TestingFramework\Core\Unit\UnitTestCase;

final class ConfigurationServiceTest extends UnitTestCase
{
    private const DEFAULT_CONFIGURATION = [
        'mcpServer' => '0',
        'mcpServerPath' => 'mcp',
        'fileImport' => '0',
        'fileImportMaximumSize' => '10485760',
        'fileImportAllowedHosts' => '',
        'fileUpload' => '0',
        'previewLinks' => '0',
        'oauth' => '0',
        'oauthClientMetadataDocuments' => '0',
        'apiKeyAuthentication' => '1',
        'mcpServerAllowedIps' => '*',
        'mcpServerAllowAdministrators' => '0',
        'deniedTables' => '',
    ];

    private ConfigurationService $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->subject = new ConfigurationService(new ExtensionConfiguration());
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS'][ConfigurationService::EXTENSION_KEY]);
        unset($GLOBALS['TYPO3_CONF_VARS']['BE']['entryPoint']);
        putenv(ConfigurationService::DENIED_TABLES_ENVIRONMENT_VARIABLE);
        parent::tearDown();
    }

    #[Test]
    public function isMcpServerActivatedReadsSwitch(): void
    {
        $this->configure(['mcpServer' => '0']);
        self::assertFalse($this->subject->isMcpServerActivated());

        $this->configure(['mcpServer' => '1']);
        self::assertTrue($this->subject->isMcpServerActivated());
    }

    public static function mcpServerPathSegmentDataProvider(): array
    {
        return [
            'default' => ['mcp', 'mcp'],
            'custom segment' => ['ai', 'ai'],
            'nested path' => ['api/mcp', 'api/mcp'],
            'surrounding slashes' => ['/api/mcp/', 'api/mcp'],
            'surrounding spaces' => ['  ai  ', 'ai'],
            'pasted full path' => ['/typo3/ai', 'ai'],
            'unreserved characters' => ['a.b_c~d-e', 'a.b_c~d-e'],
            'empty value' => ['', ConfigurationService::DEFAULT_MCP_SERVER_PATH],
            'only slashes' => ['///', ConfigurationService::DEFAULT_MCP_SERVER_PATH],
            'entry point itself' => ['/typo3', 'typo3'],
            'parent directory' => ['..', ConfigurationService::DEFAULT_MCP_SERVER_PATH],
            'current directory' => ['.', ConfigurationService::DEFAULT_MCP_SERVER_PATH],
            'parent directory inside path' => ['api/../mcp', ConfigurationService::DEFAULT_MCP_SERVER_PATH],
            'query string' => ['mcp?debug=1', ConfigurationService::DEFAULT_MCP_SERVER_PATH],
            'url' => ['https://example.org/mcp', ConfigurationService::DEFAULT_MCP_SERVER_PATH],
            'empty segment' => ['api//mcp', ConfigurationService::DEFAULT_MCP_SERVER_PATH],
            'space inside' => ['my mcp', ConfigurationService::DEFAULT_MCP_SERVER_PATH],
            'regex characters' => ['mcp.*', ConfigurationService::DEFAULT_MCP_SERVER_PATH],
        ];
    }

    #[Test]
    #[DataProvider('mcpServerPathSegmentDataProvider')]
    public function getMcpServerPathSegmentReturnsSanitizedSegment(
        string $configuredPath,
        string $expectedSegment
    ): void {
        $this->configure(['mcpServerPath' => $configuredPath]);

        self::assertSame($expectedSegment, $this->subject->getMcpServerPathSegment());
    }

    public static function mcpServerPathDataProvider(): array
    {
        return [
            'default entry point' => [null, 'mcp', '/typo3/mcp'],
            'moved entry point' => ['/admin', 'mcp', '/admin/mcp'],
            'entry point without slash' => ['admin/', 'ai', '/admin/ai'],
            'entry point as url' => ['https://backend.example.org/admin', 'mcp', '/admin/mcp'],
            'entry point as protocol relative url' => ['//backend.example.org/admin', 'mcp', '/admin/mcp'],
            'entry point at root of url' => ['https://backend.example.org/', 'mcp', '/mcp'],
            'pasted full path of moved entry point' => ['/admin', '/admin/ai', '/admin/ai'],
        ];
    }

    #[Test]
    #[DataProvider('mcpServerPathDataProvider')]
    public function getMcpServerPathIsBelowBackendEntryPoint(
        ?string $entryPoint,
        string $configuredPath,
        string $expectedPath
    ): void {
        if ($entryPoint !== null) {
            $GLOBALS['TYPO3_CONF_VARS']['BE']['entryPoint'] = $entryPoint;
        }
        $this->configure(['mcpServerPath' => $configuredPath]);

        self::assertSame($expectedPath, $this->subject->getMcpServerPath());
    }

    #[Test]
    public function isFileImportActivatedReadsSwitch(): void
    {
        $this->configure(['fileImport' => '1']);

        self::assertTrue($this->subject->isFileImportActivated());
    }

    #[Test]
    public function getFileUploadPathIsBelowMcpServerPath(): void
    {
        $this->configure(['mcpServerPath' => 'ai/mcp']);

        self::assertSame('/typo3/ai/mcp/upload', $this->subject->getFileUploadPath());
    }

    #[Test]
    public function oAuthPathsFollowTheMcpServerPath(): void
    {
        $this->configure(['mcpServerPath' => 'ai/mcp']);

        self::assertSame('/typo3/ai/mcp/authorize', $this->subject->getAuthorizationPath());
        self::assertSame('/typo3/ai/mcp/token', $this->subject->getTokenPath());
        self::assertSame('/typo3/ai/mcp/register', $this->subject->getRegistrationPath());
        self::assertSame(
            '/typo3/ai/mcp/.well-known/oauth-protected-resource',
            $this->subject->getProtectedResourceMetadataPath()
        );
        self::assertSame(
            '/.well-known/oauth-authorization-server/typo3/ai/mcp',
            $this->subject->getAuthorizationServerMetadataPath()
        );
    }

    #[Test]
    public function isOAuthActivatedReadsSwitch(): void
    {
        $this->configure(['oauth' => '0']);
        self::assertFalse($this->subject->isOAuthActivated());

        $this->configure(['oauth' => '1']);
        self::assertTrue($this->subject->isOAuthActivated());
    }

    #[Test]
    public function isApiKeyAuthenticationActivatedReadsSwitch(): void
    {
        $this->configure(['apiKeyAuthentication' => '0']);
        self::assertFalse($this->subject->isApiKeyAuthenticationActivated());

        $this->configure(['apiKeyAuthentication' => '1']);
        self::assertTrue($this->subject->isApiKeyAuthenticationActivated());
    }

    #[Test]
    public function isPreviewLinkActivatedReadsSwitch(): void
    {
        $this->configure(['previewLinks' => '1']);

        self::assertTrue($this->subject->isPreviewLinkActivated());
    }

    #[Test]
    public function isPreviewLinkActivatedIsOffByDefault(): void
    {
        $this->configure([]);

        self::assertFalse($this->subject->isPreviewLinkActivated());
    }

    #[Test]
    public function isAdministratorAccessAllowedReadsSwitch(): void
    {
        $this->configure(['mcpServerAllowAdministrators' => '0']);
        self::assertFalse($this->subject->isAdministratorAccessAllowed());

        $this->configure(['mcpServerAllowAdministrators' => '1']);
        self::assertTrue($this->subject->isAdministratorAccessAllowed());
    }

    #[Test]
    public function isFileUploadActivatedReadsSwitch(): void
    {
        $this->configure(['fileUpload' => '1']);

        self::assertTrue($this->subject->isFileUploadActivated());
    }

    #[Test]
    public function isFileUploadActivatedIsOffByDefault(): void
    {
        $this->configure([]);

        self::assertFalse($this->subject->isFileUploadActivated());
    }

    public static function fileImportMaximumSizeDataProvider(): array
    {
        return [
            'configured size' => ['2048', 2048],
            'zero falls back' => ['0', 10485760],
            'negative falls back' => ['-1', 10485760],
            'empty falls back' => ['', 10485760],
            'no number falls back' => ['much', 10485760],
        ];
    }

    #[Test]
    #[DataProvider('fileImportMaximumSizeDataProvider')]
    public function getFileImportMaximumSizeFallsBackToDefault(string $configuredSize, int $expectedSize): void
    {
        $this->configure(['fileImportMaximumSize' => $configuredSize]);

        self::assertSame($expectedSize, $this->subject->getFileImportMaximumSize());
    }

    public static function fileImportAllowedHostsDataProvider(): array
    {
        return [
            'empty' => ['', []],
            'single host' => ['example.org', ['example.org']],
            'lowercased and trimmed' => [' Example.ORG , cdn.example.org ', ['example.org', 'cdn.example.org']],
            'empty entries removed' => [',example.org,,', ['example.org']],
        ];
    }

    #[Test]
    #[DataProvider('fileImportAllowedHostsDataProvider')]
    public function getFileImportAllowedHostsReturnsNormalizedList(string $configuredHosts, array $expectedHosts): void
    {
        $this->configure(['fileImportAllowedHosts' => $configuredHosts]);

        self::assertSame($expectedHosts, $this->subject->getFileImportAllowedHosts());
    }

    public static function mcpServerAllowedIpsDataProvider(): array
    {
        return [
            'empty' => ['', []],
            'trimmed' => [' 192.168.0.0/24 , 2001:db8::/32 ', ['192.168.0.0/24', '2001:db8::/32']],
            'empty entries removed' => [',10.0.0.1,,', ['10.0.0.1']],
        ];
    }

    #[Test]
    #[DataProvider('mcpServerAllowedIpsDataProvider')]
    public function getMcpServerAllowedIpsReturnsNormalizedList(string $configuredIps, array $expectedIps): void
    {
        $this->configure(['mcpServerAllowedIps' => $configuredIps]);

        self::assertSame($expectedIps, $this->subject->getMcpServerAllowedIps());
    }

    public static function deniedTablesDataProvider(): array
    {
        return [
            'empty' => ['', []],
            'one table' => ['tx_news', ['tx_news']],
            'spaces and empty entries' => [' tx_news , ,tt_address ', ['tx_news', 'tt_address']],
            'wildcard at the end' => ['tx_powermail_domain_model_*', ['tx_powermail_domain_model_*']],
            'wildcard alone is ignored' => ['*,tx_news', ['tx_news']],
            'wildcard inside is ignored' => ['tx_*_mail', []],
            'record type is ignored' => ['tt_content.textmedia', []],
            'quotes are ignored' => ['"tx_news"', []],
        ];
    }

    #[Test]
    #[DataProvider('deniedTablesDataProvider')]
    public function getDeniedTablesReturnsValidEntries(string $configuredTables, array $expectedTables): void
    {
        $this->configure(['deniedTables' => $configuredTables]);

        self::assertSame($expectedTables, $this->subject->getDeniedTables());
    }

    #[Test]
    public function getDeniedTablesFallsBackToEnvironmentVariableWhileSettingIsEmpty(): void
    {
        putenv(ConfigurationService::DENIED_TABLES_ENVIRONMENT_VARIABLE . '=tx_news,tt_address');
        $this->configure(['deniedTables' => ' ']);

        self::assertSame(['tx_news', 'tt_address'], $this->subject->getDeniedTables());
    }

    #[Test]
    public function getDeniedTablesPrefersSettingOverEnvironmentVariable(): void
    {
        putenv(ConfigurationService::DENIED_TABLES_ENVIRONMENT_VARIABLE . '=tt_address');
        $this->configure(['deniedTables' => 'tx_news']);

        self::assertSame(['tx_news'], $this->subject->getDeniedTables());
    }

    private function configure(array $configuration): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS'][ConfigurationService::EXTENSION_KEY] = array_replace(
            self::DEFAULT_CONFIGURATION,
            $configuration
        );
    }
}
