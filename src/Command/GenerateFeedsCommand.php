<?php

namespace App\Command;

use App\Service\GenerateEkatalogXmlService;
use App\Service\GenerateHotlineXmlService;
use App\Service\GeneratePromXmlService;
use App\Service\GenerateRozetkaXmlService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:generate-feeds',
    description: 'Generate marketplace XML feeds (default: hotline + rozetka-a)',
)]
class GenerateFeedsCommand extends Command
{
    /** @var list<string> */
    private const DEFAULT_FEEDS = ['hotline', 'rozetka-a'];

    /** @var list<string> */
    private const ALLOWED_FEEDS = [
        'hotline',
        'prom',
        'ekatalog',
        'rozetka-a',
        'rozetka-p',
    ];

    public function __construct(
        private readonly GenerateHotlineXmlService $generateHotlineXmlService,
        private readonly GeneratePromXmlService $generatePromXmlService,
        private readonly GenerateEkatalogXmlService $generateEkatalogXmlService,
        private readonly GenerateRozetkaXmlService $generateRozetkaXmlService,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption(
            'feeds',
            null,
            InputOption::VALUE_REQUIRED,
            'Comma-separated feeds: hotline,prom,ekatalog,rozetka-a,rozetka-p',
            implode(',', self::DEFAULT_FEEDS),
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $this->allowLongRunningProcess();

        $requested = $this->parseFeeds((string) $input->getOption('feeds'));
        if ($requested === []) {
            $io->error('No valid feeds specified.');

            return Command::FAILURE;
        }

        $failed = [];
        foreach ($requested as $feed) {
            $io->section(sprintf('Generating %s…', $feed));
            try {
                $url = $this->generateOne($feed);
            } catch (\Throwable $e) {
                $failed[] = $feed;
                $io->error(sprintf('%s failed: %s', $feed, $e->getMessage()));
                continue;
            }

            if ($url === null || $url === '') {
                $failed[] = $feed;
                $io->error(sprintf('%s failed.', $feed));
                continue;
            }

            $io->success(sprintf('%s → %s', $feed, $url));
        }

        if ($failed !== []) {
            $io->warning('Failed feeds: ' . implode(', ', $failed));

            return Command::FAILURE;
        }

        $io->success('All requested feeds generated.');

        return Command::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function parseFeeds(string $raw): array
    {
        $parts = preg_split('/\s*,\s*/', strtolower(trim($raw))) ?: [];
        $feeds = [];
        foreach ($parts as $part) {
            if ($part === '' || ! in_array($part, self::ALLOWED_FEEDS, true)) {
                continue;
            }
            $feeds[$part] = $part;
        }

        return array_values($feeds);
    }

    private function generateOne(string $feed): ?string
    {
        return match ($feed) {
            'hotline'   => $this->generateHotlineXmlService->execute(),
            'prom'      => $this->generatePromXmlService->execute(),
            'ekatalog'  => $this->generateEkatalogXmlService->execute(),
            'rozetka-a' => $this->generateRozetkaXmlService->execute('active_for_a'),
            'rozetka-p' => $this->generateRozetkaXmlService->execute('active_for_p'),
            default     => null,
        };
    }

    private function allowLongRunningProcess(): void
    {
        if (\function_exists('set_time_limit')) {
            @set_time_limit(0);
        }

        @ini_set('max_execution_time', '0');
        @ini_set('memory_limit', '2048M');
        ignore_user_abort(true);
    }
}
