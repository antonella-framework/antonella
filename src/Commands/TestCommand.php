<?php

namespace Antonella\Commands;

use Antonella\Application;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class TestCommand extends BaseCommand
{
    protected static $defaultName = 'test';

    protected function configure()
    {
        $this->setDescription('Run the plugin PHPUnit test suite (vendor/bin/phpunit)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $dir = Application::projectDir();

        $phpunitBin = $dir . '/vendor/phpunit/phpunit/phpunit';
        if (!is_file($phpunitBin)) {
            $output->writeln('<error>phpunit no está instalado en el proyecto. Ejecuta: composer require --dev phpunit/phpunit</error>');
            return self::FAILURE;
        }

        $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($phpunitBin);
        if (is_file($dir . '/phpunit.xml') || is_file($dir . '/phpunit.xml.dist')) {
            $cmd .= ' --configuration ' . escapeshellarg($dir);
        }

        $output->writeln('<info>Antonella test:</info> ' . $cmd);
        passthru($cmd, $exitCode);

        return $exitCode === 0 ? self::SUCCESS : self::FAILURE;
    }
}
