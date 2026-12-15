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

class MakeCPT extends BaseCommand {

    // the name of the command (the part after "antonella")
    protected static $defaultName = 'make:cpt';

    protected $namespace;

    protected function configure()
    {
        
		$this->setDescription('Make a Custom Post Type')
			 ->setHelp('Example: name [--enque | -e]')
             ->addArgument('name', InputArgument::REQUIRED, 'The name of the cpt, Use => php antonella make:cpt name');
		
    }
 
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        // Setup custom styles for better visual output
        $output->getFormatter()->setStyle('success', new OutputFormatterStyle('green', null, ['bold']));
        $output->getFormatter()->setStyle('info', new OutputFormatterStyle('cyan', null, ['bold']));
        $output->getFormatter()->setStyle('error', new OutputFormatterStyle('red', null, ['bold']));
        $output->getFormatter()->setStyle('comment', new OutputFormatterStyle('yellow', null, ['bold']));
        
        $output->writeln('<info>📝 Custom Post Type Generator</info>');
        $output->writeln('   Creating new WordPress Custom Post Type...');
        $output->writeln('');

        $name = $input->getArgument('name');
        if (empty($name)) {
            $output->writeln('<error>❌ CPT name cannot be empty</error>');
            $output->writeln('<info>💡 Example: php antonella make:cpt products</info>');
            return 1;
        }
        
        $output->writeln(sprintf('<comment>🔨 Generating Custom Post Type: %s</comment>', $name));
        
        try {
            $this->makeCpt($name, $output);
            return 0;
        } catch (\Exception $e) {
            $output->writeln('<error>❌ Error creating CPT: ' . $e->getMessage() . '</error>');
            return 1;
        }
	

        return self::SUCCESS;
    }
	
	/**
     * CustomPost function
     * crea dentro del array post_types en config.php un nuevo custom.
     *
     * @author Alberto Leon <email@email.com>
     *
     * @version 1.0.0
     *
     * @param string $name el nombre del custom post type
     * @param OutputInterface $output
	 *
     * @return void
     */
    public function makeCpt($name, $output)
    {
		if (!isset($name) || empty($name)) {
            $output->writeln("<error>The name is required</error>");
            return;
        }

        // Dedupe against v2 config/cpt.php or v1 $post_types
        if ($this->usesModularConfig()) {
            $cpts = \Antonella\Classes\ConfigEditor::readArray($this->getPath('config_dir').'/cpt.php');
        } else {
            $className = sprintf('\\%1$s\\Config', $this->getNamespace());
            $cpts = (new $className())->post_types ?? [];
        }

        foreach ($cpts as $cpt) {
            $singular = $cpt['singular'] ?? '';
            $slug = $cpt['slug'] ?? '';
            if ($name === $singular || in_array(mb_strtolower($name), [mb_strtolower($singular), mb_strtolower($slug)], true)) {
                $output->writeln("<info>⚠️  The Custom Post Type \"{$name}\" already exists — skipping</info>");
                return;
            }
        }

        $element = sprintf(
            "[\n"
            . "            'singular'  => '%s',\n"
            . "            'plural'    => '%ss',\n"
            . "            'slug'      => '%s',\n"
            . "            'position'  => 99,\n"
            . "            'taxonomy'  => [],\n"
            . "            'image'     => 'antonella-icon.png',\n"
            . "            'gutenberg' => true,\n"
            . "        ]",
            $name,
            $name,
            $this->slug_title($name)
        );

        $this->enqueueToConfig('cpt', $element, '$post_types', $output);
        $output->writeln("<info>Add new Custom PostType {$name}</info>");
    }

	
	
}