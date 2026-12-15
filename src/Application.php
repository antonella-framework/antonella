<?php

namespace Antonella;

use Symfony\Component\Console\Application as BaseApplication;
use Symfony\Component\Console\Command\Command;

/**
 * Antonella Console application.
 *
 * Boots from the Composer bin proxy (vendor/bin/antonella) or the template's
 * `antonella` launcher. Auto-discovers:
 *  - the package's own commands (Antonella\Commands\*)
 *  - user commands living in {project}/src/Commands under the plugin namespace
 *
 * The whole component is dev tooling: it never ships inside the built plugin
 * (require-dev + .antonellaignore keep it out of the production .zip).
 */
class Application extends BaseApplication
{
    public const NAME = 'Antonella Framework for WordPress';
    public const VERSION = '2.0.0';

    private static string $projectDir = '';

    /**
     * Retrocompatible v1 command names -> v2 command names.
     * (`add`, `remove`, `makeup`, `namespace`, `add:action`, `add:filter`,
     * `test` already keep their v1 names and need no remap.)
     */
    private const ALIASES = [
        'make'          => 'make:controller',
        'helper'        => 'make:helper',
        'widget'        => 'make:widget',
        'cpt'           => 'make:cpt',
        'block'         => 'make:block',
        'react'         => 'make:block',
        'makeup'        => 'build',
        'updateproject' => 'refresh',
        'audit'         => 'doctor',
    ];

    public function __construct(string $projectDir = '')
    {
        self::$projectDir = rtrim($projectDir !== '' ? $projectDir : (string) getcwd(), '/\\');
        parent::__construct(self::NAME, self::VERSION);
        $this->loadCommands();
    }

    /**
     * Absolute path of the host plugin project (where its vendor/ lives).
     */
    public static function projectDir(): string
    {
        return self::$projectDir !== '' ? self::$projectDir : (string) getcwd();
    }

    /**
     * Resolve v1 aliases transparently (parent::find also honours the
     * aliases registered on each command in loadCommands()).
     */
    public function find(string $name): Command
    {
        return parent::find(self::ALIASES[$name] ?? $name);
    }

    private function loadCommands(): void
    {
        $sources = [[__DIR__ . '/Commands', 'Antonella\\Commands\\']];

        $clientCommands = self::projectDir() . '/src/Commands';
        if (is_dir($clientCommands)) {
            $sources[] = [$clientCommands, $this->clientNamespace() . '\\Commands\\'];
        }

        foreach ($sources as [$dir, $namespace]) {
            foreach (glob($dir . '/*.php') ?: [] as $file) {
                $basename = basename($file, '.php');
                if (in_array($basename, ['BaseCommand', 'index'], true)) {
                    continue;
                }
                $class = $namespace . $basename;
                // class_exists autoloads PSR-4; include_once covers clients
                // using classmap autoloading (file not yet in the classmap).
                if (!class_exists($class)) {
                    include_once $file;
                }
                if (!class_exists($class, false) || !is_subclass_of($class, Command::class)) {
                    continue;
                }
                $command = new $class();
                $aliases = array_keys(self::ALIASES, $command->getName(), true);
                if ($aliases !== []) {
                    $command->setAliases(array_unique(array_merge($command->getAliases(), $aliases)));
                }
                $this->add($command);
            }
        }
    }

    /**
     * First PSR-4 namespace declared in the client project's composer.json.
     */
    private function clientNamespace(): string
    {
        $composerFile = self::projectDir() . '/composer.json';
        if (!is_file($composerFile)) {
            return 'CH';
        }
        $composer = json_decode((string) file_get_contents($composerFile), true);
        $ns = trim((string) array_key_first($composer['autoload']['psr-4'] ?? []), '\\');
        return $ns !== '' ? $ns : 'CH';
    }
}
