<?php

namespace Antonella\Commands;
 
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Formatter\OutputFormatterStyle;
 
/**
  * @see https://code.tutsplus.com/es/tutorials/how-to-create-custom-cli-commands-using-the-symfony-console-component--cms-31274
  *		 https://symfony.com/doc/current/console
  *		 https://symfony.com/doc/current/console/input.html
  *		 https://symfony.com/doc/current/console/input.html#using-command-options		
  */
class MakeCommand extends BaseCommand {
	
    // the name of the command (the part after "antonella")
    protected static $defaultName = 'make:command';

    protected $namespace;

    protected function configure()
    {
        $this->setDescription('Make a new Command')
             ->setHelp('Set a name for you new command.')
             ->addArgument('name', InputArgument::REQUIRED, 'Name new command')
			 ->addArgument('short-code', InputArgument::REQUIRED, 'Short code command, use shortcode or short:code');
       
    }
 
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        // Setup custom styles for better visual output
        $output->getFormatter()->setStyle('success', new OutputFormatterStyle('green', null, ['bold']));
        $output->getFormatter()->setStyle('info', new OutputFormatterStyle('cyan', null, ['bold']));
        $output->getFormatter()->setStyle('error', new OutputFormatterStyle('red', null, ['bold']));
        $output->getFormatter()->setStyle('comment', new OutputFormatterStyle('yellow', null, ['bold']));
        
        $output->writeln('<info>⚙️ Command Generator</info>');
        $output->writeln('   Creating new console command...');
        $output->writeln('');
        
        $name = $this->nameArg($input, $output);
        $shortCode = (string) $input->getArgument('short-code');

        if ($name === null) {
            $output->writeln('<info>💡 Example: php antonella make:command MyCommand my:command</info>');
            return self::FAILURE;
        }
        if (!preg_match('/^[a-z0-9:_-]+$/i', $shortCode)) {
            $output->writeln('<error>❌ Invalid short-code — use letters, digits, colon, dash, underscore</error>');
            return self::FAILURE;
        }

        $data = [
			'name' => $name,
			'short_code' => $shortCode
		];
		
        $output->writeln(sprintf('<comment>🔨 Generating command: %s (%s)</comment>', $data['name'], $data['short_code']));
        
        try {
            $this->makeNewCommand($data, $output);
            return self::SUCCESS;
        } catch (\Exception $e) {
            $output->writeln('<error>❌ Error creating command: ' . $e->getMessage() . '</error>');
            return self::FAILURE;
        }
    }
    /**
     * Crea un fichero helpers para albergar funciones auxiliares.
     *
     * @param array $data Nombre del comando junto a su short code
     * 	Uso:	php antonella make:command <name> short:code
     */
    public function makeNewCommand($data, $output)
    {
		extract($data);
		
        $this->namespace = $this->getNamespace();
		$name = strrpos($name, 'Command') === false ? $name.'Command' : $name;
		$target = $this->getPath('commands', $name);

		if (!is_dir(dirname($target))) {
			mkdir(dirname($target), 0755, true);
		}

		// Stub: published override in dev/stubs or package stub (src/Stubs)
        $StubGenerator = 'Antonella\Classes\StubGenerator';
        $stub = new $StubGenerator(
            $this->getPath('stubs', 'command'),
            $target
        );

		// remplace
		$stub->render([
			'%NAMESPACE%' => $this->namespace . '\\Commands',
			'%CLASSNAME%' => $name,
			'%SHORTCODE%' => $short_code
		]);

		$output->writeln("<info>The ClassName $name.php created into src/Commands folder</info>");
    }
    
}