<?php

declare(strict_types=1);

namespace In2code\In2mcp\Tests\Functional\Command;

use In2code\In2mcp\Command\CreateApiKeyCommand;
use In2code\In2mcp\Tests\Functional\AbstractFunctionalTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class CreateApiKeyCommandTest extends AbstractFunctionalTestCase
{
    private const WARNING = 'Administrators are refused';

    public static function warningDataProvider(): array
    {
        return [
            'administrator while administrators are not allowed' => ['admin', '0', true],
            'administrator while administrators are allowed' => ['admin', '1', false],
            'editor while administrators are not allowed' => ['editor', '0', false],
        ];
    }

    #[Test]
    #[DataProvider('warningDataProvider')]
    public function createdKeyWarnsOnlyWhenItsAdministratorIsRefused(
        string $username,
        string $isAdministratorAllowed,
        bool $isWarned
    ): void {
        $GLOBALS['TYPO3_CONF_VARS']['EXTENSIONS']['in2mcp']['mcpServerAllowAdministrators'] = $isAdministratorAllowed;
        $commandTester = new CommandTester($this->get(CreateApiKeyCommand::class));

        $commandTester->execute(['backendUser' => $username]);

        $output = preg_replace('~\s+~', ' ', $commandTester->getDisplay());
        self::assertSame(Command::SUCCESS, $commandTester->getStatusCode());
        self::assertMatchesRegularExpression('~^\d+\.~m', $commandTester->getDisplay());
        self::assertSame($isWarned, str_contains($output, self::WARNING));
    }
}
