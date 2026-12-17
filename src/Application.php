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
        $dirs = [__DIR__ . '/Commands'];

        $clientCommands = self::projectDir() . '/src/Commands';
        if (is_dir($clientCommands)) {
            $dirs[] = $clientCommands;
        }
        // Projects may register extra command dirs in composer.json:
        //   "extra": { "antonella": { "command-dirs": ["modules/X/Commands"] } }
        foreach ($this->extraCommandDirs() as $dir) {
            if (is_dir($dir)) {
                $dirs[] = $dir;
            }
        }

        foreach ($dirs as $dir) {
            foreach (glob($dir . '/*.php') ?: [] as $file) {
                // FQCN is read from the file itself — works for any
                // namespace, no guessing from directory conventions.
                $class = self::fqcnFromFile($file);
                if ($class === null) {
                    continue;
                }
                // class_exists autoloads PSR-4; include_once covers clients
                // using classmap autoloading (file not yet in the classmap).
                if (!class_exists($class)) {
                    include_once $file;
                }
                if (!class_exists($class, false) || !is_subclass_of($class, Command::class)) {
                    continue;
                }
                // Skip classes that cannot be constructed bare — a command
                // requiring constructor args would fatal the whole launcher.
                $refl = new \ReflectionClass($class);
                $ctor = $refl->getConstructor();
                if (!$refl->isInstantiable()
                    || ($ctor !== null && $ctor->getNumberOfRequiredParameters() > 0)
                ) {
                    continue;
                }
                $command = new $class();
                // Abstract helpers / base classes have no command name.
                if ($command->getName() === null || $command->getName() === '') {
                    continue;
                }
                $aliases = array_keys(self::ALIASES, $command->getName(), true);
                if ($aliases !== []) {
                    $command->setAliases(array_unique(array_merge($command->getAliases(), $aliases)));
                }
                $this->add($command);
            }
        }
    }

    /**
     * Extract the first declared `namespace X; class Y` from a PHP file.
     */
    private static function fqcnFromFile(string $file): ?string
    {
        $src = file_get_contents($file, false, null, 0, 8192);
        if ($src === false
            || !preg_match('/namespace\s+([\w\\\\]+)\s*;/', $src, $ns)
            || !preg_match('/\bclass\s+(\w+)/', $src, $cl)
        ) {
            return null;
        }
        return $ns[1] . '\\' . $cl[1];
    }

    /**
     * Extra command directories declared by the client project via
     * composer.json "extra.antonella.command-dirs".
     *
     * @return string[]
     */
    private function extraCommandDirs(): array
    {
        $composerFile = self::projectDir() . '/composer.json';
        if (!is_file($composerFile)) {
            return [];
        }
        $composer = json_decode((string) file_get_contents($composerFile), true);
        $dirs = $composer['extra']['antonella']['command-dirs'] ?? [];
        return array_map(
            fn ($d) => self::projectDir() . '/' . ltrim((string) $d, '/\\'),
            is_array($dirs) ? $dirs : []
        );
    }
}
