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

class MakeBlock extends BaseCommand {

    // the name of the command (the part after "antonella")
    protected static $defaultName = 'make:block';
    
    protected $namespace;
	
	protected function configure()
    {
        
		$this->setDescription('Make a Gutenberg block (block.json structure, --dynamic for render_callback)')
			 ->setHelp('Example: php antonella make:block namespace/name [--dynamic] [--legacy] [--enque | -e]')
             ->addArgument('name', InputArgument::REQUIRED, 'The block name with her namespace, Use => namespace/name')
			 ->addOption('dynamic', 'd', InputOption::VALUE_NONE, 'Dynamic block rendered from PHP (render.php + render_callback)')
			 ->addOption('callable', 'c', InputOption::VALUE_NONE, 'Alias of --dynamic')
			 ->addOption('legacy', null, InputOption::VALUE_NONE, 'Legacy dev/components JS scaffold instead of block.json')
			 ->addOption('enque', 'e', InputOption::VALUE_NONE, 'If set to true, the new block is added to config/blocks.php');
		
    }
 
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        // Setup custom styles for better visual output
        $output->getFormatter()->setStyle('success', new OutputFormatterStyle('green', null, ['bold']));
        $output->getFormatter()->setStyle('info', new OutputFormatterStyle('cyan', null, ['bold']));
        $output->getFormatter()->setStyle('error', new OutputFormatterStyle('red', null, ['bold']));
        $output->getFormatter()->setStyle('comment', new OutputFormatterStyle('yellow', null, ['bold']));
        
        $output->writeln('<info>🧩 Gutenberg Block Generator</info>');
        $output->writeln('   Creating new WordPress Gutenberg block...');
        $output->writeln('');

        $data = $this->nameArg($input, $output, 'name', '/^[a-z0-9]+(-[a-z0-9]+)*\/[a-z0-9]+(-[a-z0-9]+)*$/');
        if ($data === null) {
            $output->writeln('<info>💡 Example: php antonella make:block namespace/blockname</info>');
            return self::FAILURE;
        }
        
		$option = [
			'callable' => $input->getOption('callable') || $input->getOption('dynamic'),
			'legacy'   => $input->getOption('legacy'),
			'enque'    => $input->getOption('enque'),
		];
		
        $optionsText = [];
        if ($option['callable']) $optionsText[] = 'callable';
        if ($option['enque']) $optionsText[] = 'auto-enqueue';
        $optionsStr = !empty($optionsText) ? ' (' . implode(', ', $optionsText) . ')' : '';
        
        $output->writeln(sprintf('<comment>🔨 Generating Gutenberg block: %s%s</comment>', $data, $optionsStr));
        
        try {
            $this->makeGutenbergBlock($data, $output, $option);
            return 0;
        } catch (\Exception $e) {
            $output->writeln('<error>❌ Error creating block: ' . $e->getMessage() . '</error>');
            return 1;
        }
	

        return self::SUCCESS;
    }

	
	/**
     *	Crea un block de gutenberg haciendo uso de js moderno.
     *
     * 	@params array $data La data para crear el block
     *	Uso
     *		php antonella block namespace/block-name [--callable] [--enque]
     *	Donde
     *		--callable Indica que se trata de un block dynamic y sera renderizado desde php
     *		--enque	Si queremos que se agregue al array $gutenberg_blocks[]
     */
    protected function makeGutenbergBlock($data, $output, $option)
    {
        if (empty($option['legacy'])) {
            $this->makeBlockJson($data, $output, $option);
            return;
        }

		if (isset($data) && !empty($data)) {
            $block = str_replace('\\', '/', $data);
            if (count(explode('/', $block)) == 1) {
                // si no le proporcionamos un namespace agrega 'antonella' por default
                $block = sprintf('antonella/%s', $block);
            }

            // creamos el directorio dentro de components
            $folder = array_reverse(explode('/', $block))[0];
            $target = str_replace('\\', '/', sprintf($this->getDirBase().'/dev/components/%s/index.js', $folder));
            if (!file_exists(dirname($target))) {
                mkdir(dirname($target), 0755, true);
                $output->writeln(sprintf("<info>The directory %s has been created</info>", dirname($target)));
            }
        }

        // creamos el fichero index.js mediante la plantilla ./stubs/block.stub
        // ó ./stubs/server-side-block.stub
        $StubGenerator ='Antonella\Classes\StubGenerator';
        $template = 'block';
        if ($option['callable']) {
            $template = 'server-side-block';
        }
        $stub = new $StubGenerator(
            $this->getPath('stubs', $template),	// __DIR__ . '/stubs/block.stub',
            $target
        );
        $stub->render([
            '%BLOCK%' => $block,
            '%TITLE%' => ucwords($folder),
        ]);

        file_put_contents($this->getDirBase()."/dev/components/$folder/editor.css", '/* Your style for editor and front-end */', FILE_APPEND | LOCK_EX);
        file_put_contents($this->getDirBase()."/dev/components/$folder/style.css", '/* Your style for front-end */', FILE_APPEND | LOCK_EX);
        $output->writeln("<info>Your block $folder has been created</info>");

		if ($option['enque']) {
			
			$target = $this->getPath('config');							// src/config.php
            $content = explode("\n", file_get_contents($target));

            if (!$option['callable']) {
                $this->__search_and_replace($content,
                [
                    'public$gutenberg_blocks=[' => sprintf("\tpublic \$gutenberg_blocks = [ \n\t\t'%s' => [],", $block),	// append
                ]);
            } else {
                // Dynamic Block
                $slug = str_replace('/', '_', $block);
                $this->__search_and_replace($content,
                [
                    'public$gutenberg_blocks=[' => sprintf("\tpublic \$gutenberg_blocks = [ \n\t\t'%s' => [\n\t\t\t'render_callback' => __NAMESPACE__ . '\Gutenberg::%s_render_callback'\n\t\t],", $block, $slug),	// append
                ]);

                // Todo append render_callback Gutenber file
                $gutenberg = $this->getPath('gutenberg');	// src/Gutenberg.php
                $contenido = explode("\n", file_get_contents($gutenberg));
                $this->__search_and_replace($contenido, [
                    '}/*generatedwithantonellaframework*/' => sprintf("\n\tpublic static function %s_render_callback(\$attr){\n\t\t\\\\TODO\n\t}\n} /* generated with antonella framework */", $slug),
                ]);

                $nuevoContenido = implode("\n", $contenido);
                file_put_contents($gutenberg, $nuevoContenido);
                $output->writeln("<info>The src/Gutenberg.php File has been updated</info>");
            }
            $newContent = implode("\n", $content);
            file_put_contents($target, $newContent);

            $output->writeln("<info>The Config.php File has been updated</info>");

            // Todo append component componets/index.js
            $content = explode("\n", file_get_contents(str_replace('\\', '/', $this->getDirBase().'/dev/components/index.js')));
            $found = false;
            foreach ($content as $line) {
                if (trim($line) === sprintf('import "./%s"', $folder)) {
                    $found = true;
                    break;
                }
            }

            if (!$found) {
                file_put_contents($this->getDirBase().'/dev/components/index.js', sprintf("\nimport \"./%s\";", $folder), FILE_APPEND | LOCK_EX);
                $output->writeln("<info>The dev/components/index.js File has been updated</info>");
            }
        }

	}

    /**
     * v2 block scaffold: assets/blocks/{name}/block.json (+ render.php when
     * dynamic) registered through config/blocks.php as ['path' => ...].
     * The runtime registers it via register_block_type() on init.
     */
    protected function makeBlockJson($data, $output, $option)
    {
        $block = str_replace('\\', '/', $data);
        if (count(explode('/', $block)) === 1) {
            $block = sprintf('antonella/%s', $block); // default namespace
        }
        $folder = array_reverse(explode('/', $block))[0];
        $blockDir = $this->getDirBase() . '/assets/blocks/' . $folder;

        if (is_dir($blockDir)) {
            $output->writeln("<error>❌ Block already exists: assets/blocks/{$folder}</error>");
            return;
        }
        mkdir($blockDir, 0755, true);

        $json = [
            '$schema'     => 'https://schemas.wp.org/trunk/block.json',
            'apiVersion'  => 3,
            'name'        => $block,
            'version'     => '1.0.0',
            'title'       => ucwords(str_replace('-', ' ', $folder)),
            'category'    => 'widgets',
            'icon'        => 'smiley',
            'description' => 'Generated by Antonella Framework',
            'supports'    => ['html' => false],
            'editorScript'=> 'file:./index.js',
            'editorStyle' => 'file:./editor.css',
            'style'       => 'file:./style.css',
        ];
        if ($option['callable']) {
            $json['render'] = 'file:./render.php';
        }

        file_put_contents($blockDir . '/block.json', json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
        // No-build scaffold: uses the wp.* globals the editor already provides,
        // so the block works without @wordpress/scripts or any bundler.
        // Dynamic blocks (render.php) must serialize nothing — save() => null.
        $saveBody = $option['callable']
            ? 'return null;'
            : "return element.createElement('p', blockEditor.useBlockProps.save(), '{$block}');";
        $js = <<<JS
( function ( blocks, blockEditor, element ) {
    blocks.registerBlockType( '{$block}', {
        edit: function () {
            return element.createElement(
                'p',
                blockEditor.useBlockProps(),
                '{$block}'
            );
        },
        save: function () {
            {$saveBody}
        },
    } );
} )( window.wp.blocks, window.wp.blockEditor, window.wp.element );

JS;
        file_put_contents($blockDir . '/index.js', $js);
        // Dependency manifest — register_block_type picks it up automatically
        // next to file:./index.js; without it the wp.* scripts are not
        // guaranteed to load in the editor.
        file_put_contents(
            $blockDir . '/index.asset.php',
            "<?php\n\nreturn [\n    'dependencies' => [ 'wp-blocks', 'wp-block-editor', 'wp-element' ],\n    'version' => '1.0.0',\n];\n"
        );
        file_put_contents($blockDir . '/editor.css', "/* Editor styles */\n");
        file_put_contents($blockDir . '/style.css', "/* Frontend styles */\n");

        if ($option['callable']) {
            file_put_contents(
                $blockDir . '/render.php',
                "<?php\n\ndefined('ABSPATH') or exit;\n\n/** Dynamic render for {$block}. @var array \$attributes */\n?>\n<div <?php echo get_block_wrapper_attributes(); ?>>\n    <!-- TODO -->\n</div>\n"
            );
            $output->writeln("<info>🧩 Dynamic block render.php created (renders server-side)</info>");
        }

        $output->writeln("<info>✅ Block scaffold created: assets/blocks/{$folder}/ (block.json)</info>");

        if ($option['enque']) {
            $element = sprintf("['path' => 'assets/blocks/%s']", $folder);
            $this->enqueueToConfig('blocks', $element, '$gutenberg_blocks', $output);
        } else {
            $output->writeln('<info>💡 Tip: use --enque (-e) to register it in config/blocks.php</info>');
        }
    }
}