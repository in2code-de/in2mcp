<?php

declare(strict_types=1);

namespace In2code\In2mcp\Tests\Functional;

use In2code\In2mcp\Domain\Mcp\Tool\ToolInterface;
use In2code\In2mcp\Domain\Mcp\Tool\ToolRegistry;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Context\WorkspaceAspect;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Http\NormalizedParams;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\TestingFramework\Core\Functional\FunctionalTestCase;

// The user is initialized like BackendUserAuthenticator does it, only protocol and api key are left out
abstract class AbstractFunctionalTestCase extends FunctionalTestCase
{
    protected const ADMIN = 1;
    protected const EDITOR = 2;
    protected const EDITOR_WITHOUT_MCP = 3;

    private const ENDPOINT_URL = 'https://typo3-testing.local/typo3/mcp';
    private const ENDPOINT_HOST = 'typo3-testing.local';

    protected array $testExtensionsToLoad = ['in2code/in2mcp'];

    protected array $pathsToLinkInTestInstance = [
        'typo3conf/ext/in2mcp/Tests/Functional/Fixtures/Sites' => 'typo3conf/sites',
    ];

    protected array $configurationToUseInTestInstance = [
        'EXTENSIONS' => [
            'in2mcp' => [
                'mcpServer' => '1',
                'mcpServerPath' => 'mcp',
                'mcpServerAllowedIps' => '*',
                // Most tests run as administrator, the tests of the setting switch it off themselves
                'mcpServerAllowAdministrators' => '1',
                'deniedTables' => '',
                'fileImport' => '0',
                'fileImportMaximumSize' => '10485760',
                'fileImportAllowedHosts' => '',
                'fileUpload' => '0',
                'previewLinks' => '0',
                'oauth' => '0',
                'oauthClientMetadataDocuments' => '0',
                'apiKeyAuthentication' => '1',
            ],
        ],
    ];

    /**
     * The first read of an extension configuration that is missing in the instance (like the one of EXT:backend)
     * synchronizes all of them and writes $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS'] into the configuration file every
     * test of a test case shares. Synchronizing here, before a test changes a setting, keeps such a change in its test.
     */
    protected function setUp(): void
    {
        parent::setUp();
        // A test that switches a setting must not leave it switched for the tests after it
        $configuration = $this->configurationToUseInTestInstance['EXTENSIONS']['in2mcp'];
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['in2mcp'] = $configuration;
        $this->get(ExtensionConfiguration::class)->synchronizeExtConfTemplateWithLocalConfigurationOfAllExtensions();
        $this->importCSVDataSet(__DIR__ . '/Fixtures/BackendUsers.csv');
        $this->importCSVDataSet(__DIR__ . '/Fixtures/Pages.csv');
    }

    protected function loginAs(int $userUid): void
    {
        $request = new ServerRequest(self::ENDPOINT_URL, 'POST', null, [], ['HTTP_HOST' => self::ENDPOINT_HOST]);
        $request = $request
            ->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE)
            ->withAttribute('normalizedParams', NormalizedParams::createFromRequest($request));
        $GLOBALS['TYPO3_REQUEST'] = $request;

        $backendUser = $this->setUpBackendUser($userUid);
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        $this->get(Context::class)->setAspect('workspace', new WorkspaceAspect(max(0, $backendUser->workspace)));
    }

    // The editor may see 110 and 130 only, the others are on pages or in a language without access
    protected function createMatchesTheEditorMayNotSee(string $bodytext = ''): void
    {
        $connection = $this->get(ConnectionPool::class)->getConnectionForTable('tt_content');
        $connection->insert('pages', [
            'uid' => 6,
            'pid' => 5,
            'title' => 'Readable below a page that is not',
            'perms_everybody' => 31,
        ]);
        $pageAndLanguage = [
            100 => [4, 0],
            101 => [5, 0],
            102 => [6, 0],
            103 => [2, 1],
            110 => [2, 0],
            120 => [4, 0],
            121 => [5, 0],
            122 => [6, 0],
            123 => [2, 1],
            130 => [2, 0],
        ];
        foreach ($pageAndLanguage as $uid => [$pageUid, $languageId]) {
            $connection->insert('tt_content', [
                'uid' => $uid,
                'pid' => $pageUid,
                'sys_language_uid' => $languageId,
                'CType' => 'text',
                'header' => 'needle',
                'bodytext' => $bodytext,
            ]);
        }
    }

    /**
     * @param array<string, mixed> $arguments
     */
    protected function callTool(string $name, array $arguments = []): mixed
    {
        return $this->getTool($name)->execute($arguments);
    }

    protected function getTool(string $name): ToolInterface
    {
        $tools = array_filter(
            $this->get(ToolRegistry::class)->getTools(),
            static fn (ToolInterface $tool): bool => $tool->getName() === $name
        );
        self::assertCount(1, $tools, 'Tool "' . $name . '" is not registered');
        return reset($tools);
    }
}
