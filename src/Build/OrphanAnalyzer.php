<?php

namespace Antonella\Build;

use PhpParser\Node;
use PhpParser\NodeFinder;
use PhpParser\ParserFactory;

/**
 * Static analysis for orphaned development code in production files.
 *
 * Scans PHP sources for references to dev-only packages (Symfony Console,
 * the Antonella CLI itself, PHPUnit, Composer) and active debug calls
 * (dd(), dump(), ray(), var_dump()) that must never ship in the .zip.
 */
final class OrphanAnalyzer
{
    private const DEV_NAMESPACES = [
        'Symfony\\Component\\Console',
        'PHPUnit\\',
        'Composer\\',
        // The Antonella CLI package itself. NOT 'Antonella\\' alone: after
        // `antonella namespace` the plugin's own code lives under
        // Antonella\<PluginNS>, which must never be flagged.
        'Antonella\\Commands',
        'Antonella\\Build',
        'Antonella\\Audit',
        'Antonella\\Classes',
        'Antonella\\Tests',
        'Antonella\\Application', // exact-match leaf class
    ];

    private const DEV_FUNCTIONS = ['dd', 'dump', 'ray', 'var_dump'];

    /**
     * Analyze all .php files under the given directories.
     *
     * @param string[] $dirs Absolute directories to scan
     * @return array<int,array{file:string,line:int,message:string}>
     */
    public function analyzeDirs(array $dirs): array
    {
        $findings = [];
        foreach ($dirs as $dir) {
            if (!is_dir($dir)) {
                continue;
            }
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS)
            );
            foreach ($iterator as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    array_push($findings, ...$this->analyzeCode(
                        (string) file_get_contents($file->getPathname()),
                        $file->getPathname()
                    ));
                }
            }
        }
        return $findings;
    }

    /**
     * @return array<int,array{file:string,line:int,message:string}>
     */
    public function analyzeCode(string $code, string $file = ''): array
    {
        $findings = [];
        $parser = (new ParserFactory())->createForNewestSupportedVersion();

        try {
            $ast = $parser->parse($code);
        } catch (\Throwable $e) {
            return [['file' => $file, 'line' => 0, 'message' => 'No se pudo parsear: ' . $e->getMessage()]];
        }

        if ($ast === null) {
            return [];
        }

        $finder = new NodeFinder();

        foreach ($finder->findInstanceOf($ast, Node\Name::class) as $name) {
            $fq = ltrim($name->toString(), '\\');
            foreach (self::DEV_NAMESPACES as $dev) {
                if ($fq === rtrim($dev, '\\') || str_starts_with($fq, $dev)) {
                    $findings[] = [
                        'file' => $file,
                        'line' => $name->getStartLine(),
                        'message' => "Referencia a paquete dev: $fq",
                    ];
                    break;
                }
            }
        }

        foreach ($finder->findInstanceOf($ast, Node\Expr\FuncCall::class) as $call) {
            if (!$call->name instanceof Node\Name) {
                continue;
            }
            $fn = strtolower($call->name->toString());
            if (in_array($fn, self::DEV_FUNCTIONS, true)) {
                $findings[] = [
                    'file' => $file,
                    'line' => $call->getStartLine(),
                    'message' => "Llamada de depuración activa: {$fn}()",
                ];
            }
        }

        return $findings;
    }
}
