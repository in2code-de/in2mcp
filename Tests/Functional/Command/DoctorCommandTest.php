<?php

declare(strict_types=1);

namespace In2code\In2mcp\Tests\Functional\Command;

use In2code\In2mcp\Command\DoctorCommand;
use In2code\In2mcp\Tests\Functional\AbstractFunctionalTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use TYPO3\CMS\Core\Database\ConnectionPool;

final class DoctorCommandTest extends AbstractFunctionalTestCase
{
    #[Test]
    public function aWorkingInstallationSucceeds(): void
    {
        $this->setSettings(['mcpServerAllowAdministrators' => '0']);

        $commandTester = $this->runDoctor();

        $output = $this->getOutput($commandTester);
        self::assertSame(Command::SUCCESS, $commandTester->getStatusCode(), $output);
        self::assertStringContainsString('/typo3/mcp', $output);
        self::assertStringContainsString('Editors with MCP', $output);
        self::assertStringNotContainsString('[WARNING]', $output);
        self::assertStringNotContainsString('[ERROR]', $output);
    }

    public static function problemDataProvider(): array
    {
        return [
            'server is off' => [['mcpServer' => '0'], [], '[ERROR]', '"mcpServer"', Command::FAILURE],
            'no way to authenticate' => [
                ['apiKeyAuthentication' => '0', 'oauth' => '0'],
                [],
                '[ERROR]',
                '"apiKeyAuthentication"',
                Command::FAILURE,
            ],
            'invalid path' => [['mcpServerPath' => '../mcp'], [], '[WARNING]', '"../mcp"', Command::SUCCESS],
            'administrators are allowed' => [
                ['mcpServerAllowAdministrators' => '1'],
                [],
                '[WARNING]',
                '"mcpServerAllowAdministrators"',
                Command::SUCCESS,
            ],
            'invalid client address' => [
                ['mcpServerAllowedIps' => '192.168.*.*,office.example.org'],
                [],
                '[ERROR]',
                '"office.example.org"',
                Command::FAILURE,
            ],
            'client address outside of the backend addresses' => [
                ['mcpServerAllowedIps' => '192.168.1.0/24,160.79.104.0/21'],
                ['IPmaskList' => '192.168.*.*'],
                '[WARNING]',
                '160.79.104.0/21 is not',
                Command::SUCCESS,
            ],
            'every client address but a restricted backend' => [
                ['mcpServerAllowedIps' => '*'],
                ['IPmaskList' => '192.168.*.*'],
                '[WARNING]',
                '[BE][IPmaskList]',
                Command::SUCCESS,
            ],
            'backend is locked for editors' => [[], ['adminOnly' => 1], '[WARNING]', '[BE][adminOnly]', Command::SUCCESS],
        ];
    }

    /**
     * @param array<string, string> $settings
     * @param array<string, int|string> $backendConfiguration
     */
    #[Test]
    #[DataProvider('problemDataProvider')]
    public function aProblemIsReportedWithItsSetting(
        array $settings,
        array $backendConfiguration,
        string $status,
        string $message,
        int $exitCode
    ): void {
        $this->setSettings($settings + ['mcpServerAllowAdministrators' => '0']);
        $GLOBALS['TYPO3_CONF_VARS']['BE'] = $backendConfiguration + $GLOBALS['TYPO3_CONF_VARS']['BE'];

        $commandTester = $this->runDoctor();

        $output = $this->getOutput($commandTester);
        self::assertStringContainsString($status, $output);
        self::assertStringContainsString($message, $output);
        self::assertSame($exitCode, $commandTester->getStatusCode(), $output);
    }

    #[Test]
    public function anInstallationWhereNobodyMayUseMcpFails(): void
    {
        $this->setSettings(['mcpServerAllowAdministrators' => '0']);
        $this->get(ConnectionPool::class)->getConnectionForTable('be_groups')
            ->update('be_groups', ['custom_options' => 'in2mcp:accessible,other:in2mcp'], ['uid' => 1]);

        $commandTester = $this->runDoctor();

        self::assertSame(Command::FAILURE, $commandTester->getStatusCode());
        self::assertStringContainsString('Nobody may use MCP', $this->getOutput($commandTester));
    }

    #[Test]
    public function anInvalidUrlIsRefused(): void
    {
        $commandTester = $this->runDoctor(['--url' => 'www.example.org']);

        self::assertSame(Command::FAILURE, $commandTester->getStatusCode());
        self::assertStringContainsString('https://www.example.org', $this->getOutput($commandTester));
    }

    /**
     * @param array<string, string> $settings
     */
    private function setSettings(array $settings): void
    {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['in2mcp'] = $settings
            + $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['in2mcp'];
    }

    /**
     * @param array<string, string> $input
     */
    private function runDoctor(array $input = []): CommandTester
    {
        $commandTester = new CommandTester($this->get(DoctorCommand::class));
        $commandTester->execute($input);
        return $commandTester;
    }

    private function getOutput(CommandTester $commandTester): string
    {
        return (string)preg_replace('~\s+~', ' ', $commandTester->getDisplay());
    }
}
