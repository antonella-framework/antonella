<?php

namespace Antonella\Commands;

use Antonella\Classes\ConfigEditor;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * config:list — inspect everything registered in the plugin's config/*.php
 */
class ConfigListCommand extends BaseCommand
{
    protected static $defaultName = 'config:list';

    /** config key => [file, human label, row formatter] */
    private const SECTIONS = [
        'actions'    => ['actions.php', 'Actions (add_action)', 'hook'],
        'filters'    => ['filters.php', 'Filters (add_filter)', 'hook'],
        'shortcodes' => ['shortcodes.php', 'Shortcodes', 'pair'],
        'post'       => ['post.php', 'POST mappings', 'keyval'],
        'get'        => ['get.php', 'GET mappings', 'keyval'],
        'cpt'        => ['cpt.php', 'Custom Post Types', 'cpt'],
        'taxonomies' => ['taxonomies.php', 'Taxonomies', 'taxonomy'],
        'api'        => ['api.php', 'REST API', 'api'],
        'menu'       => ['menu.php', 'Admin menu', 'menu'],
        'blocks'     => ['blocks.php', 'Blocks', 'block'],
        'widgets'    => ['widgets.php', 'Widgets', 'assoc'],
        'options'    => ['options.php', 'Plugin options', 'assoc'],
        'database'   => ['database.php', 'Database', 'database'],
    ];

    protected function configure()
    {
        $this->setDescription('List what is registered in config/*.php')
            ->addOption('type', 't', InputOption::VALUE_REQUIRED, 'Filter sections (comma separated): ' . implode(',', array_keys(self::SECTIONS)));
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $dir = $this->getDirBase() . '/config';
        if (!is_dir($dir)) {
            $output->writeln('<error>❌ No config/ directory found in this project</error>');
            return self::FAILURE;
        }

        $filter = array_filter(array_map('trim', explode(',', (string) ($input->getOption('type') ?? ''))));

        foreach (self::SECTIONS as $key => [$file, $label, $mode]) {
            if ($filter !== [] && !in_array($key, $filter, true)) {
                continue;
            }
            $data = ConfigEditor::readArray($dir . '/' . $file);
            $output->writeln('');
            $output->writeln("<info>═══ {$label} <comment>(config/{$file})</comment> ═══</info>");
            $rows = $this->formatRows($data, $mode, $key);
            if ($rows === []) {
                $output->writeln('   <comment>(empty)</comment>');
            } else {
                foreach ($rows as $row) {
                    $output->writeln('   ' . $row);
                }
            }
        }

        return self::SUCCESS;
    }

    /** @return string[] */
    private function formatRows(array $data, string $mode, string $key): array
    {
        $rows = [];
        switch ($mode) {
            case 'hook': // [hook, callback, priority, args]
                foreach ($data as $item) {
                    if (is_array($item) && isset($item[0])) {
                        $cb = $this->callback($item[1] ?? null);
                        $rows[] = sprintf('%s → %s (prio %s, args %s)', $item[0], $cb, $item[2] ?? 10, $item[3] ?? 1);
                    }
                }
                break;
            case 'pair': // ['tag', callback]
                foreach ($data as $item) {
                    if (is_array($item) && isset($item[0])) {
                        $rows[] = sprintf('[%s] → %s', $item[0], $this->callback($item[1] ?? null));
                    }
                }
                break;
            case 'keyval': // 'key' => callback
                foreach ($data as $k => $v) {
                    $cb = is_array($v) && isset($v['callback']) ? $v['callback'] : $v;
                    $nonce = is_array($v) ? sprintf(' [nonce:%s]', ($v['nonce'] ?? true) ? 'on' : 'off') : '';
                    $rows[] = sprintf('%s → %s%s', $k, $this->callback($cb), $nonce);
                }
                break;
            case 'cpt':
                foreach ($data as $item) {
                    if (is_array($item)) {
                        $rows[] = sprintf('%s (%s)', $item['singular'] ?? '?', $item['slug'] ?? '?');
                    }
                }
                break;
            case 'taxonomy':
                foreach ($data as $item) {
                    if (is_array($item)) {
                        $rows[] = sprintf(
                            '%s (%s) → %s',
                            $item['singular'] ?? '?',
                            $item['slug'] ?? '?',
                            $item['post_type'] ?? '?'
                        );
                    }
                }
                break;
            case 'api':
                foreach ($data['routes'] ?? [] as $r) {
                    $route = $r['route'] ?? $r[0] ?? '?';
                    $rows[] = sprintf('%s [%s] → %s', $route, $r['methods'] ?? $r[1] ?? '?', $this->callback($r['callback'] ?? $r[2] ?? null));
                }
                break;
            case 'menu':
                foreach ($data as $item) {
                    if (is_array($item)) {
                        $rows[] = sprintf('%s [%s]', $item['name'] ?? '?', implode('>', (array) ($item['path'] ?? [])));
                    }
                }
                break;
            case 'block':
                foreach ($data as $item) {
                    $rows[] = is_array($item) ? ($item['path'] ?? json_encode($item)) : (string) $item;
                }
                break;
            case 'database':
                foreach (($data['tables'] ?? []) as $i => $t) {
                    if (is_array($t)) {
                        $rows[] = 'table: ' . ($t['name'] ?? $i);
                    }
                }
                foreach (array_keys($data['updates'] ?? []) as $t) {
                    $rows[] = 'updates: ' . $t;
                }
                break;
            case 'assoc':
            default:
                foreach ($data as $k => $v) {
                    if (is_scalar($v)) {
                        $rendered = var_export($v, true);
                    } elseif (is_array($v)) {
                        // Compact one-line JSON beats a bare "array(4)" — the
                        // shape is usually what you want to eyeball.
                        $rendered = (string) json_encode($v, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                    } else {
                        $rendered = get_debug_type($v);
                    }
                    $rows[] = sprintf('%s => %s', is_int($k) ? "#$k" : $k, $rendered);
                }
        }
        return $rows;
    }

    private function callback(mixed $cb): string
    {
        if (is_array($cb)) {
            $class = is_object($cb[0] ?? null) ? get_class($cb[0]) : (string) ($cb[0] ?? '?');
            return $class . '::' . ($cb[1] ?? '?');
        }
        if ($cb instanceof \Closure) {
            return 'Closure';
        }
        return (string) $cb;
    }
}
