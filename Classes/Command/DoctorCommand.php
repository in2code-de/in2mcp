<?php

declare(strict_types=1);

namespace In2code\In2mcp\Command;

use In2code\In2mcp\Domain\Mcp\Check\CheckRegistry;
use In2code\In2mcp\Domain\Model\CheckResult;
use In2code\In2mcp\Domain\Model\CheckStatus;
use In2code\In2mcp\Domain\Service\EndpointCheckService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Throwable;

#[AsCommand(
    name: 'in2mcp:doctor',
    description: 'Check the configuration of the MCP server and, with --url, whether clients can reach it'
)]
class DoctorCommand extends Command
{
    private const URL_PATTERN = '~^https?://[^/?#@\s]+/?$~i';
    private const COLORS = [
        CheckStatus::Ok->value => 'green',
        CheckStatus::Warning->value => 'yellow',
        CheckStatus::Error->value => 'red',
    ];

    public function __construct(
        private readonly CheckRegistry $checkRegistry,
        private readonly EndpointCheckService $endpointCheckService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(
            'url',
            'u',
            InputOption::VALUE_REQUIRED,
            'Host of the installation, for example https://www.example.org - sends requests to the endpoint'
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $url = trim((string)$input->getOption('url'));
        if ($url !== '' && preg_match(self::URL_PATTERN, $url) !== 1) {
            $io->error('The url has to be scheme and host only, for example https://www.example.org');
            return Command::FAILURE;
        }

        try {
            $results = [
                ...$this->checkRegistry->check(),
                ...($url === '' ? [] : $this->endpointCheckService->check($url)),
            ];
        } catch (Throwable $exception) {
            $io->error($exception->getMessage());
            return Command::FAILURE;
        }

        array_walk($results, fn (CheckResult $result) => $this->writeResult($io, $result));
        $hasError = in_array(
            CheckStatus::Error,
            array_map(static fn (CheckResult $result): CheckStatus => $result->status, $results),
            true
        );
        return $hasError ? Command::FAILURE : Command::SUCCESS;
    }

    private function writeResult(SymfonyStyle $io, CheckResult $result): void
    {
        $io->writeln(sprintf(
            '<fg=%s>[%s]</> %s: %s',
            self::COLORS[$result->status->value],
            $result->status->value,
            $result->title,
            OutputFormatter::escape($result->message)
        ));
    }
}
