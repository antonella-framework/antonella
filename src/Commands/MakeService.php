<?php

namespace Antonella\Commands;

use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Output\OutputInterface;

class MakeService extends BaseCommand
{
    protected static $defaultName = 'make:service';

    protected function configure()
    {
        $this->setDescription('Make a Service class in src/Services')
            ->addArgument('name', InputArgument::REQUIRED, 'Service class name');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $name = $this->nameArg($input, $output);
        if ($name === null) {
            return self::FAILURE;
        }
        if (strrpos($name, 'Service') === false) {
            $name .= 'Service';
        }

        $target = $this->getPath('services', $name);
        if (!is_dir(dirname($target))) {
            mkdir(dirname($target), 0755, true);
        }
        if (is_file($target)) {
            $output->writeln("<error>❌ Service already exists: {$name}</error>");
            return self::FAILURE;
        }

        $stub = new \Antonella\Classes\StubGenerator($this->getPath('stubs', 'service'), $target);
        $stub->render([
            '%NAMESPACE%' => $this->getNamespace(),
            '%CLASSNAME%' => $name,
        ]);

        $output->writeln("<info>✅ Service created: src/Services/{$name}.php</info>");
        return self::SUCCESS;
    }
}
