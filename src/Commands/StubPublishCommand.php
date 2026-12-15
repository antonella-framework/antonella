<?php

namespace Antonella\Commands;

use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * stub:publish — copy the package stubs into dev/stubs/ so the project
 * can override generator templates.
 */
class StubPublishCommand extends BaseCommand
{
    protected static $defaultName = 'stub:publish';

    protected function configure()
    {
        $this->setDescription('Publish generator stubs to dev/stubs/ for customization');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $source = dirname(__DIR__) . '/Stubs';
        $target = $this->getDirBase() . '/dev/stubs';

        if (!is_dir($target)) {
            mkdir($target, 0755, true);
        }

        $copied = 0;
        foreach (glob($source . '/*.stub') ?: [] as $stub) {
            $dest = $target . '/' . basename($stub);
            if (is_file($dest)) {
                $output->writeln('<comment>   skip (exists): ' . basename($stub) . '</comment>');
                continue;
            }
            copy($stub, $dest);
            $output->writeln('<info>   published: ' . basename($stub) . '</info>');
            $copied++;
        }

        $output->writeln($copied
            ? "<info>✅ {$copied} stub(s) published to dev/stubs/</info>"
            : '<comment>All stubs already published.</comment>');

        return self::SUCCESS;
    }
}
