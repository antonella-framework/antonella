<?php

namespace Antonella\Commands;

use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Formatter\OutputFormatterStyle;

/**
 * Generates a custom taxonomy entry in config/taxonomies.php (v2)
 * or the legacy $taxonomies property of src/Config.php (v1).
 *
 * Example: php antonella make:taxonomy Genre --post-type=book
 */
class MakeTaxonomy extends BaseCommand {

    protected static $defaultName = 'make:taxonomy';

    protected function configure()
    {
        $this->setDescription('Make a custom taxonomy')
             ->setHelp('Example: php antonella make:taxonomy Genre --post-type=book')
             ->addArgument('name', InputArgument::REQUIRED, 'The singular name of the taxonomy')
             ->addOption('post-type', 'p', InputOption::VALUE_REQUIRED, 'The post type slug the taxonomy is attached to', 'post');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->getFormatter()->setStyle('success', new OutputFormatterStyle('green', null, ['bold']));
        $output->getFormatter()->setStyle('info', new OutputFormatterStyle('cyan', null, ['bold']));
        $output->getFormatter()->setStyle('error', new OutputFormatterStyle('red', null, ['bold']));
        $output->getFormatter()->setStyle('comment', new OutputFormatterStyle('yellow', null, ['bold']));

        $output->writeln('<info>🏷️  Custom Taxonomy Generator</info>');

        $name = $this->nameArg($input, $output, 'name', '/^[A-Za-z0-9_-]+$/');
        if ($name === null) {
            $output->writeln('<info>💡 Example: php antonella make:taxonomy Genre --post-type=book</info>');
            return self::FAILURE;
        }

        try {
            $postType = $this->cleanName((string) $input->getOption('post-type'), '/^[A-Za-z0-9_-]+$/');
            $this->makeTaxonomy($name, $postType, $output);
            return self::SUCCESS;
        } catch (\Exception $e) {
            $output->writeln('<error>❌ Error creating taxonomy: ' . $e->getMessage() . '</error>');
            return self::FAILURE;
        }
    }

    /**
     * Appends the taxonomy definition to the taxonomies config unless
     * an entry with the same singular name or slug already exists.
     *
     * @param string $name Singular taxonomy name
     * @param string $postType Post type slug the taxonomy is attached to
     * @param OutputInterface $output
     */
    public function makeTaxonomy($name, $postType, $output)
    {
        if ($this->usesModularConfig()) {
            $taxonomies = \Antonella\Classes\ConfigEditor::readArray($this->getPath('config_dir') . '/taxonomies.php');
        } else {
            $className = sprintf('\%1$s\Config', $this->getNamespace());
            $taxonomies = (new $className())->taxonomies ?? [];
        }

        foreach ($taxonomies as $tx) {
            $singular = $tx['singular'] ?? '';
            $slug = $tx['slug'] ?? '';
            if (in_array(mb_strtolower($name), [mb_strtolower($singular), mb_strtolower($slug)], true)) {
                $output->writeln("<info>⚠️  The taxonomy \"{$name}\" already exists — skipping</info>");
                return;
            }
        }

        $element = sprintf(
            "[\n"
            . "            'post_type' => '%s',\n"
            . "            'singular'  => '%s',\n"
            . "            'plural'    => '%ss',\n"
            . "            'slug'      => '%s',\n"
            . "        ]",
            $this->slug_title($postType),
            $name,
            $name,
            $this->slug_title($name)
        );

        $this->enqueueToConfig('taxonomies', $element, '$taxonomies', $output);
        $output->writeln("<info>Add new Taxonomy {$name} for post type {$postType}</info>");
    }
}
