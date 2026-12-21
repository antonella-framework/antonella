<?php

namespace Antonella\Commands;

use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Formatter\OutputFormatterStyle;

/**
 * Generates a plugin option entry in config/options.php (v2)
 * or the legacy $plugin_options property of src/Config.php (v1).
 * Options are created on activation via add_option() and deleted
 * on uninstall.
 *
 * Example: php antonella make:option default_status "publish"
 */
class MakeOption extends BaseCommand {

    protected static $defaultName = 'make:option';

    protected function configure()
    {
        $this->setDescription('Make a plugin option (stored in the database on activation)')
             ->setHelp('Example: php antonella make:option default_status "publish"')
             ->addArgument('key', InputArgument::REQUIRED, 'The option name, e.g. default_status')
             ->addArgument('value', InputArgument::OPTIONAL, 'The default value', '');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->getFormatter()->setStyle('success', new OutputFormatterStyle('green', null, ['bold']));
        $output->getFormatter()->setStyle('info', new OutputFormatterStyle('cyan', null, ['bold']));
        $output->getFormatter()->setStyle('error', new OutputFormatterStyle('red', null, ['bold']));
        $output->getFormatter()->setStyle('comment', new OutputFormatterStyle('yellow', null, ['bold']));

        $output->writeln('<info>⚙️  Plugin Option Generator</info>');

        $key = $this->nameArg($input, $output, 'key', '/^[A-Za-z0-9_-]+$/');
        if ($key === null) {
            $output->writeln('<info>💡 Example: php antonella make:option default_status "publish"</info>');
            return self::FAILURE;
        }

        try {
            $this->makeOption($key, (string) $input->getArgument('value'), $output);
            return self::SUCCESS;
        } catch (\Exception $e) {
            $output->writeln('<error>❌ Error creating option: ' . $e->getMessage() . '</error>');
            return self::FAILURE;
        }
    }

    /**
     * Appends the option to the options config unless the key already exists.
     *
     * @param string $key Option name
     * @param string $value Default value stored on activation
     * @param OutputInterface $output
     */
    public function makeOption($key, $value, $output)
    {
        if ($this->usesModularConfig()) {
            $options = \Antonella\Classes\ConfigEditor::readArray($this->getPath('config_dir') . '/options.php');
        } else {
            $className = sprintf('\%1$s\Config', $this->getNamespace());
            $options = (new $className())->plugin_options ?? [];
        }

        if (array_key_exists($key, $options)) {
            $output->writeln("<info>⚠️  The option \"{$key}\" already exists — skipping</info>");
            return;
        }

        $element = sprintf("'%s' => %s", $key, var_export($value, true));

        $this->enqueueToConfig('options', $element, '$plugin_options', $output);
        $output->writeln("<info>Add new Option {$key}</info>");
    }
}
