<?php

namespace Antonella\Commands;

use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Output\OutputInterface;

class MakeTest extends BaseCommand
{
    protected static $defaultName = 'make:test';

    protected function configure()
    {
        $this->setDescription('Make a PHPUnit test in tests/')
            ->addArgument('name', InputArgument::REQUIRED, 'Test class name');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $name = $this->nameArg($input, $output);
        if ($name === null) {
            return self::FAILURE;
        }
        if (strrpos($name, 'Test') === false) {
            $name .= 'Test';
        }

        $target = $this->getDirBase() . '/tests/' . $name . '.php';
        if (!is_dir(dirname($target))) {
            mkdir(dirname($target), 0755, true);
        }
        if (is_file($target)) {
            $output->writeln("<error>❌ Test already exists: {$name}</error>");
            return self::FAILURE;
        }

        $stub = new \Antonella\Classes\StubGenerator($this->getPath('stubs', 'test'), $target);
        $stub->render([
            '%NAMESPACE%' => $this->getNamespace(),
            '%CLASSNAME%' => $name,
        ]);

        $output->writeln("<info>✅ Test created: tests/{$name}.php</info>");
        $output->writeln('<comment>Tip: declara "autoload-dev": {"psr-4": {"{NS}\\\\Tests\\\\": "tests/"}} en composer.json</comment>');
        return self::SUCCESS;
    }
}
