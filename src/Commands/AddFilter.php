<?php

namespace Antonella\Commands;

use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Formatter\OutputFormatterStyle;
 
/**
  * @see https://code.tutsplus.com/es/tutorials/how-to-create-custom-cli-commands-using-the-symfony-console-component--cms-31274
  *		 https://symfony.com/doc/current/console
  *		 https://symfony.com/doc/current/console/input.html
  *		 https://symfony.com/doc/current/console/input.html#using-command-options		
  */

class AddFilter extends BaseCommand {
	
	// the name of the command (the part after "antonella")
    protected static $defaultName = 'add:filter';
    
    protected $namespace;    
    
    protected function configure()
    {
        
		$this->setDescription('Add a filter hook')
			 ->setHelp('Example: the_content:ExampleController@add_text_to_content [--enque | -e]')
             ->addArgument('data', InputArgument::REQUIRED, 'The hook next to the controller and its method, Use => tag:Controller@method:priority:num_args')
			 ->addOption('enque', 'e', InputOption::VALUE_NONE, 'If set to true, the hook is added to the config.php file');
		
    }
 
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        // Setup custom styles for better visual output
        $output->getFormatter()->setStyle('success', new OutputFormatterStyle('green', null, ['bold']));
        $output->getFormatter()->setStyle('info', new OutputFormatterStyle('cyan', null, ['bold']));
        $output->getFormatter()->setStyle('error', new OutputFormatterStyle('red', null, ['bold']));
        $output->getFormatter()->setStyle('comment', new OutputFormatterStyle('yellow', null, ['bold']));
        
        $output->writeln('<info>📎 Filter Hook Generator</info>');
        $output->writeln('   Creating WordPress-style filter hooks...');
        $output->writeln('');

        $data = $input->getArgument('data');
		$option = $input->getOption('enque');
		$this->addFilter($data, $output, $option);
	

        return self::SUCCESS;
    }
	
	/**
     *	Añade un hook de tipo filter y lo encola al array $add_filter[] del fichero config.php.
     *
     *	@param array $data argumentos de la linea de comando
     *	Uso
     *		php antonella add:action tag:Controller@method:prioridad:num_args --enque
     *		php antonella add:action tag:Controller@method --enque
     *
     *	@see https://developer.wordpress.org/reference/functions/add_action/
     */
    public function addFilter($data, $output, $option)
    {
        try {
			// Parse input data with validation
			$output->writeln('<comment>🔍 Parsing filter hook data...</comment>');
			
			list($tag, $callable, $priority, $args) = array_pad(explode(':', $data), 4, null);
			
			if (!$tag || !$callable) {
				$output->writeln('<error>❌ Invalid data format. Expected: tag:Controller@method:priority:args</error>');
				$output->writeln('<info>💡 Example: the_content:ExampleController@add_text_to_content:10:1</info>');
				return 1;
			}
			
			$priority = $priority ?? 10; 		// IF IS_NULL asigna le 10
			$args = $args ?? 1; 				// Si IS_NULL asigna le 1
			list($controller, $method) = array_pad(explode('@', $callable), 2, 'index');

			// Components end up in file paths / method names — validate them.
			try {
			    $tag = $this->cleanName($tag, '/^[\w.-]+$/');
			    $controller = $this->cleanName($controller);
			    $method = $this->cleanName($method);
			} catch (\InvalidArgumentException $e) {
			    $output->writeln('<error>❌ ' . $e->getMessage() . '</error>');
			    return 1;
			}

			$output->writeln(sprintf('<info>⚙️  Processing: %s -> %s@%s (priority: %s, args: %s)</info>', $tag, $controller, $method, $priority, $args));
			$output->writeln('');
			
			$namespace = $this->getNamespace(); // devuelve el namespace ppal
			$class = str_replace('/', '\\', sprintf('%s\Controllers\%s', $namespace, $controller));

			/* Si no existe el method o el controller lo añade y/o crea */
			if (!$this->methodExistsInArtifact($class, $method)) {
				$output->writeln('<comment>🔨 Creating missing method...</comment>');
				$this->__append_method_to_class([
					'class' => $class,
					'method' => $method,
					'args' => $args, ]);
				$output->writeln("<success>✅ Method '$method' has been added to Controller '$class'</success>");
			} else {
				$output->writeln("<info>📝 Method '$method' already exists in Controller '$class'</info>");
			}

			/* Encolamos el metodo a config/filters.php (v2) o src/Config.php (v1) */
			if ($option) {
				$output->writeln('');
				$output->writeln('<comment>📦 Updating configuration file...</comment>');

				try {
					$classRel = substr($class, strlen($namespace)); // \Controllers\Foo
					$key = [$tag, $class, $method];

					if ($this->usesModularConfig()) {
						$existing = \Antonella\Classes\ConfigEditor::readArray($this->getPath('config_dir').'/filters.php');
						$element = sprintf("['%s', [%s::class, '%s'], %d, %d]", $tag, $class, $method, (int)$priority, (int)$args);
					} else {
						$config = $this->newConfig();
						$existing = $config->add_filter ?? [];
						$element = sprintf("['%s', [__NAMESPACE__ . '%s','%s'], %d, %d]", $tag, $classRel, $method, (int)$priority, (int)$args);
					}

					if ($this->__in_array($key, $existing)) {
						$output->writeln('<info>⚠️  Filter hook already exists — skipping duplicate</info>');
						return 0;
					}

					$this->enqueueToConfig('filters', $element, '$add_filter', $output);

				} catch (\Exception $e) {
					$output->writeln('<error>❌ Error updating configuration: ' . $e->getMessage() . '</error>');
					return 1;
				}
			} else {
				$output->writeln('');
				$output->writeln('<info>💡 Tip: Use --enque (-e) flag to add this hook to config</info>');
			}
			
			$output->writeln('');
			$output->writeln('<success>✨ Filter hook generation completed successfully!</success>');
			return 0;
			
		} catch (\Exception $e) {
			$output->writeln('<error>❌ Unexpected error: ' . $e->getMessage() . '</error>');
			return 1;
		}
    }
}