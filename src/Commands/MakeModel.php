<?php

namespace Antonella\Commands;

use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ConfirmationQuestion;

class MakeModel extends BaseCommand
{
    protected static $defaultName = 'make:model';

    protected function configure()
    {
        $this->setDescription('Make a Model in src/Models (lightweight $wpdb by default, --eloquent for ORM)')
            ->addArgument('name', InputArgument::REQUIRED, 'Model class name')
            ->addOption('table', 't', InputOption::VALUE_REQUIRED, 'Table name (default: slugged class name)')
            ->addOption('eloquent', null, InputOption::VALUE_NONE, 'Generate an Eloquent model (requires wordpress-eloquent-models)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $name = $this->nameArg($input, $output);
        if ($name === null) {
            return self::FAILURE;
        }
        $table = $input->getOption('table') ?: $this->slug_title($name, '_');
        $eloquent = (bool) $input->getOption('eloquent');

        if ($eloquent && !$this->eloquentInstalled()) {
            $helper = $this->getHelper('question');
            $install = $helper->ask($input, $output, new ConfirmationQuestion(
                '<info>❓ El módulo ORM no está instalado. ¿Ejecutar "composer require antonella-framework/wordpress-eloquent-models --no-interaction" ahora? (y/N) </info>',
                false
            ));
            if (!$install) {
                $output->writeln('<comment>Cancelado. Instala el módulo con "php antonella add model" y reintenta.</comment>');
                return self::FAILURE;
            }
            chdir($this->getDirBase());
            passthru('composer require antonella-framework/wordpress-eloquent-models --no-interaction', $code);
            if ($code !== 0) {
                $output->writeln('<error>❌ La instalación del módulo ORM falló</error>');
                return self::FAILURE;
            }
        }

        $target = $this->getPath('models', $name);
        if (!is_dir(dirname($target))) {
            mkdir(dirname($target), 0755, true);
        }
        if (is_file($target)) {
            $output->writeln("<error>❌ Model already exists: {$name}</error>");
            return self::FAILURE;
        }

        $stubName = $eloquent ? 'model-eloquent' : 'model';
        $stub = new \Antonella\Classes\StubGenerator($this->getPath('stubs', $stubName), $target);
        $stub->render([
            '%NAMESPACE%' => $this->getNamespace(),
            '%CLASSNAME%' => $name,
            '%TABLE%' => $table,
        ]);

        $output->writeln(sprintf(
            '<info>✅ Model created: src/Models/%s.php (%s)</info>',
            $name,
            $eloquent ? 'Eloquent' : '$wpdb lightweight'
        ));
        return self::SUCCESS;
    }

    private function eloquentInstalled(): bool
    {
        $lock = $this->getDirBase() . '/composer.lock';
        if (!is_file($lock)) {
            return false;
        }
        return str_contains((string) file_get_contents($lock), 'wordpress-eloquent-models');
    }
}
