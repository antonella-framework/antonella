<?php

namespace Antonella\Commands;
 
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Formatter\OutputFormatterStyle;
use Symfony\Component\Console\Input\InputOption;
 
/**
  * @see https://code.tutsplus.com/es/tutorials/how-to-create-custom-cli-commands-using-the-symfony-console-component--cms-31274
  *		 https://symfony.com/doc/current/console
  *		 https://symfony.com/doc/current/console/input.html
  *		 https://symfony.com/doc/current/console/input.html#using-command-options		
  */

class MakeShortcode extends BaseCommand {

    // the name of the command (the part after "antonella")
    protected static $defaultName = 'make:shortcode';
    
    protected $namespace;

    protected function configure()
    {
        
		$this->setDescription('Make a shortcode')
			 ->setHelp('Example: name:ExampleController@shortcode [--enque | -e]')
             ->addArgument('data', InputArgument::REQUIRED, 'The shortcode next to the controller and its method, Use => name:Controller@method')
			 ->addOption('enque', 'e', InputOption::VALUE_NONE, 'If set to true, the new shortcode is added to the config.php file');
		
    }
 
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        // Setup custom styles for better visual output
        $output->getFormatter()->setStyle('success', new OutputFormatterStyle('green', null, ['bold']));
        $output->getFormatter()->setStyle('info', new OutputFormatterStyle('cyan', null, ['bold']));
        $output->getFormatter()->setStyle('error', new OutputFormatterStyle('red', null, ['bold']));
        $output->getFormatter()->setStyle('comment', new OutputFormatterStyle('yellow', null, ['bold']));
        
        $output->writeln('<info>📜 Shortcode Generator</info>');
        $output->writeln('   Creating new WordPress shortcode...');
        $output->writeln('');

        $data = $input->getArgument('data');
        if (empty($data)) {
            $output->writeln('<error>❌ Shortcode data cannot be empty</error>');
            $output->writeln('<info>💡 Example: php antonella make:shortcode myshortcode:Controller@method</info>');
            return 1;
        }
        
		$option = $input->getOption('enque');
        $output->writeln(sprintf('<comment>🔨 Generating shortcode: %s%s</comment>', $data, $option ? ' (with auto-enqueue)' : ''));
        
        try {
            $this->makeShortcode($data, $output, $option);
            return 0;
        } catch (\Exception $e) {
            $output->writeln('<error>❌ Error creating shortcode: ' . $e->getMessage() . '</error>');
            return 1;
        }
	

        return self::SUCCESS;
    }

	
	/**
     * Crea un shortCode y lo añade al array $shortcodes[] del fichero config.php.
     *
     * @param array $data Datos de entrada
     * 	Use:
     *  	php antonella make:shortcode name:Controller@method [--enque | -e]
     */
    protected function makeShortcode($data, $output, $option)
    {
		$parts = explode(':', $data);
        if (count($parts) < 2 || trim($parts[0]) === '' || trim($parts[1]) === '') {
            $output->writeln('<error>❌ Invalid format. Expected: name:Controller@method</error>');
            $output->writeln('<info>💡 Example: php antonella make:shortcode guitar_list:GuitarController@render</info>');
            return;
        }
		list($tag, $callable) = $parts;
        list($controller, $method) = array_pad(explode('@', $callable), 2, 'short_code');

        // Components end up in file paths / method names — validate them.
        $tag = $this->cleanName($tag, '/^[\w.-]+$/');
        $controller = $this->cleanName($controller);
        $method = $this->cleanName($method);

        $namespace = $this->getNamespace();
        $class = str_replace('/', '\\', sprintf('%s\Controllers\%s', $namespace, $controller));


        /* Si no existe el method o el controller lo añade y/o crea */
        if (!$this->methodExistsInArtifact($class, $method)) {
            $this->__append_method_to_class([
                'class' => $class,
                'method' => $method,
            ]);
            $output->writeln("<info>The method $method has been added to Controller $class.php</info>");
        }

        /* Encolamos el metodo a config/shortcodes.php (v2) o src/Config.php (v1) */
        if ($option) {
            $classRel = substr($class, strlen($namespace)); // \Controllers\Foo
            $key = [$tag, $class, $method];

            if ($this->usesModularConfig()) {
                $existing = \Antonella\Classes\ConfigEditor::readArray($this->getPath('config_dir').'/shortcodes.php');
                $element = sprintf("['%s', [%s::class, '%s']]", $tag, $class, $method);
            } else {
                $config = $this->newConfig();
                $existing = $config->shortcodes ?? [];
                $element = sprintf("['%s', __NAMESPACE__ . '%s::%s']", $tag, $classRel, $method);
            }

            if ($this->__in_array($key, $existing)) {
                $output->writeln('<info>⚠️  Shortcode already exists — skipping duplicate</info>');
                return;
            }

            $this->enqueueToConfig('shortcodes', $element, '$shortcodes', $output);
        }
	}
}