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

class MakeWidget extends BaseCommand {

    // the name of the command (the part after "antonella")
    protected static $defaultName = 'make:widget';

    protected $namespace;

    protected function configure()
    {
        
		$this->setDescription('Make a widget in the folder src/Widgets')
			 ->setHelp('Set a name for you widget. For example MyFirstWidget [--enque | -e]')
             ->addArgument('name', InputArgument::REQUIRED, 'Name for you widget')
			 ->addOption('enque', 'e', InputOption::VALUE_NONE, 'If set to true, the new widget is added to the config.php file');
		
    }
 
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        // Setup custom styles for better visual output
        $output->getFormatter()->setStyle('success', new OutputFormatterStyle('green', null, ['bold']));
        $output->getFormatter()->setStyle('info', new OutputFormatterStyle('cyan', null, ['bold']));
        $output->getFormatter()->setStyle('error', new OutputFormatterStyle('red', null, ['bold']));
        $output->getFormatter()->setStyle('comment', new OutputFormatterStyle('yellow', null, ['bold']));
        
        $output->writeln('<info>🧩 Widget Generator</info>');
        $output->writeln('   Creating new WordPress widget...');
        $output->writeln('');

        $inputName = $this->nameArg($input, $output);
        if ($inputName === null) {
            $output->writeln('<info>💡 Example: php antonella make:widget MyWidget</info>');
            return self::FAILURE;
        }

        $name = $this->prepare(ucfirst($inputName));
        $option = $input->getOption('enque');
        
        $output->writeln(sprintf('<comment>🔨 Generating widget: %s%s</comment>', $name, $option ? ' (with auto-enqueue)' : ''));
        
        try {
            $this->makeWidget($name, $output, $option);
            return 0;
        } catch (\Exception $e) {
            $output->writeln('<error>❌ Error creating widget: ' . $e->getMessage() . '</error>');
            return 1;
        }
	

        return self::SUCCESS;
    }

	
	/**
     *	Crea un widget desde la consola.
     *
     *	@param array $data arguments leidos desde la consola
	 *	@param OutputInterface $output Salida por pantalla
	 *  @param string $option option
     *	@param string --enque Optional indica si queremos añadirlo al array widgets de config.php
     *	example => php antonella widget MyFirstWidget
     * 	example => php antonella widget MyFirtWidget [--enque | -e]
     */
    protected function makeWidget($data, $output, $option)
    {
        
		$namespace = $this->getNamespace();

        $target = $this->getPath('widgets', $data);
        if (!file_exists(dirname($target))) {
            mkdir(dirname($target), 0755, true);
        }
		
        if (file_exists($target)) {
            // El archivo ya existe — no es un error: el usuario puede querer
            // solo registrarlo en config con -e. Saltamos la generación.
            $output->writeln('<comment>⚠️  El archivo ya existe — se omite la generación y se continúa con el registro</comment>');
        } else {
            // Crea una clase a partir de una fichero plantilla (dev/stubs/controller.stub)
            $StubGenerator = 'Antonella\Classes\StubGenerator';
            $stub = new $StubGenerator(
                $this->getPath('stubs', 'widget'),
                $target
            );

            $stub->render([
                '%NAMESPACE%' => $namespace.'\\Widgets',
                '%CLASSNAME%' => $data,
            ]);
        }

        /* Comprobamos si hemos pasado el parametro --enque */
        if ($option) {
            if ($this->usesModularConfig()) {
                $element = sprintf("%s\\Widgets\\%s::class", $namespace, $data);
            } else {
                $element = sprintf("__NAMESPACE__ . '\\Widgets\\%s'", $data);
            }
            $this->enqueueToConfig('widgets', $element, '$widgets', $output);
		}

        $output->writeln("<info>The Widget $data.php created into src/Widgets folder</info>");
	}

    private function prepare($name) {
        $name = preg_replace('/\.php$/i', '', $name);               // removemos el .php
        $name = preg_replace('/Widget$/', '', $name).'Widget';      // removemos el sufix 'Widget' y lo añadimos

        return $name;
    }
}