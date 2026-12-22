<?php

namespace Antonella\Commands;

use Antonella\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

class BaseCommand extends Command
{
    private array $paths;

    private string $dir;

    protected $understant = '<comment>Antonella no understand you. please read the manual in https://antonellaframework.com</comment>';

    protected $testdir = "wp-test";

    protected $port = 8010;

    public function __construct()
    {
        // Symfony 7 removed the static $defaultName lookup; subclasses still
        // declare it for readability, so we forward it to the constructor.
        parent::__construct(isset(static::$defaultName) ? static::$defaultName : null);

        $this->dir = Application::projectDir();

        $this->paths = [
            'controllers' => $this->dir.'/src/Controllers',
            'commands'    => $this->dir.'/src/Commands',   // v2: user commands live in src/Commands
            'widgets'     => $this->dir.'/src/Widgets',
            'helpers'     => $this->dir.'/src/Helpers',
            'services'    => $this->dir.'/src/Services',
            'models'      => $this->dir.'/src/Models',
            'classes'     => $this->dir.'/dev/Classes',
            'blocks'      => $this->dir.'/dev/components',
            'stubs'       => is_dir($this->dir.'/dev/stubs')
                                ? $this->dir.'/dev/stubs'        // published project overrides
                                : dirname(__DIR__).'/Stubs',     // package stubs
            'config'      => $this->dir.'/src/Config.php',
            'config_dir'  => $this->dir.'/config',         // v2 modular config/
            'gutenberg'   => $this->dir.'/src/Gutenberg.php',
        ];
    }

    /**
     * Normalize a user-supplied class/file name: strips a trailing `.php`
     * (rtrim('.php') would eat real characters, e.g. "help.php" -> "hel")
     * and rejects path separators / traversal — a name must never escape
     * the target directory.
     */
    protected function cleanName(string $raw, string $pattern = '/^[A-Za-z_]\w*$/'): string
    {
        $name = preg_replace('/\.php$/i', '', trim($raw));
        if (!preg_match($pattern, (string) $name)) {
            throw new \InvalidArgumentException("Invalid name '{$raw}' — only letters, digits and underscores" . ($pattern === '/^[A-Za-z_]\w*$/' ? '' : ' (vendor/name format)') . ' are allowed');
        }
        return $name;
    }

    /**
     * Read + validate a `name`-style argument; prints the error and
     * returns null on invalid input (caller must early-return FAILURE).
     */
    protected function nameArg(InputInterface $input, OutputInterface $output, string $arg = 'name', ?string $pattern = null): ?string
    {
        try {
            return $this->cleanName((string) $input->getArgument($arg), $pattern ?? '/^[A-Za-z_]\w*$/');
        } catch (\InvalidArgumentException $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');
            return null;
        }
    }

    public function getPath($dir, $file = '')
    {
        $dir = strtolower($dir);

        switch ($dir) {
            case 'stubs':
                $ext = '.stub';
                break;
            default:
                $ext = '.php';
        }

        return
            !empty($file) ?
                str_replace('\\', '/', $this->paths[strtolower($dir)].'/'.$file.$ext) :
                    str_replace('\\', '/', $this->paths[strtolower($dir)]);
    }

    /**
     * devuelve el namespace (principal) desde composer.json del proyecto
     **/
    public function getNamespace()
    {
        $composer = file_get_contents($this->dir.'/composer.json');
        $composer_json = json_decode($composer);
        $psr = $composer_json->autoload->{'psr-4'};
        $namespace = substr(key((array)$psr), 0, -1);

        return $namespace;
    }

    /** devuelve el directorio base */
    public function getDirBase()
    {
        return $this->dir;
    }

    /**
     * Busca y remplaza un valor sobre memoria.
     *
     * @param array $content Contenido del fichero donde cada posicon del aray contine una linea del fichero
     * @param array $search  Array asociativo que tiene como clave el valor a buscar y como valor el dato de remplazo, haciendo dicho remplazo sobre memoria
     */
    public function __search_and_replace(&$content, $search)
    {
        foreach ($content as $key => $line) {
            $value = preg_replace('/\s+/', '', $line);

            $coma = '';
            if (isset($content[$key + 1])) {
                $coma = substr(preg_replace('/\s+/', '', $content[$key + 1]), 0, 1) === '[' ? ',' : '';
            }

            $content[$key] = isset($search[$value]) ? $search[$value].$coma : $line;
        }
    }

    /**
     * Busca y reemplaza un valor sobre memoria
     * Por cada linea busca y reemplaza entre varias opciones ($data)
     * @param array $content Array de string donde cada posición corresponde con una linea del fichero
     * @param array $data Array asociativo multidimensional [ ['search1' => 'replace1'], ['search2' => 'replace2'] ... [] ]
     */
    public function __replace_if_matches(&$content, $data)
    {
        foreach ($content as $key => $line) {
            $value = mb_strtolower(preg_replace('/\s+/', ' ', $line));

            foreach ($data as $search => $replace) {
                $search = mb_strtolower(preg_replace('/\s+/', ' ', $search));
                if (substr($value, 0, strlen($search)) == $search) {
                    $content[$key] = $replace;
                    break;
                }
            }
        }
    }

    /**
     *	Añade un nuevo method a una clase, si el controlador no existe se crea.
     *
     *	@param array $data La Data para crear el Controlador y el Method
     */
    public function __append_method_to_class($data)
    {
        $args = 1;
        extract($data);
        $markwater = '}/*generatedwithantollenaframework*/';

        $controller = array_reverse(explode('\\', $class))[0];
        $target = $this->getPath('controllers', $controller);

        if (file_exists($target)) {
            $content = explode("\n", file_get_contents($target));
            $result = 'append method class';

            $pattern = [
                '}/*generatedwithantollenaframework*/',
                '}',
            ];

            $params = [];
            if ($args > 1 && isset($args)) {
                for ($i = 1; $i <= $args; ++$i) {
                    $params[] = '$arg'.$i;
                }
            }
            $args = implode(', ', $params);

            $found = false;
            foreach ($content as $key => $line) {
                $value = preg_replace('/\s+/', '', $line);
                if ($value === $pattern[0]) {
                    $found = true;
                    $content[$key] = sprintf("\tpublic static function %s(%s){\n\t\t//TODO\n\t}\n\n} /* generated with antollena framework */", $method, $args);
                    echo "Method Class Added\n";
                    break;
                }
            }

            if (!$found) {
                $i = count($content) - 1;
                while ($i >= 0 && !$found) {
                    $value = preg_replace('/\s+/', '', $line);
                    if ($value === $pattern[1]) {
                        $found = true;
                        $content[$key] = sprintf("\tpublic static function %s(%s){\n\t\t//TODO\n\t}\n\n} /* generated with antollena framework */", $method, $args);
                        echo "Method Class Added\n";
                        break;
                    }
                    --$i;
                }
            }

            $newContent = implode("\n", $content);
            file_put_contents($target, $newContent);
        } else {
            $result = 'created controller & method class';

            $classname = array_reverse(explode('\\', $class))[0];
            $namespace = rtrim($class, '\\'.$classname);

            $StubGenerator = 'Antonella\Classes\StubGenerator';
            $stub = new $StubGenerator(
                $this->getPath('stubs', 'controller-with-method'),
                $target
            );

            $params = [];
            if ($args > 1 && isset($args)) {
                for ($i = 1; $i <= $args; ++$i) {
                    $params[] = '$arg'.$i;
                }
            }
            $args = implode(', ', $params);

            $stub->render([
                '%NAMESPACE%' => $namespace,
                '%CLASSNAME%' => $classname,
                '%METHOD%' => $method,
                '%PARAMS%' => $args,
            ]);
        }
    }

    /**
     * convierte un string en un slug string
     * @params $title string la cadena a convertir
     * @params $char char caracter a reemplazar el espacio en blanco
     */
    public function slug_title($title, $char = '-')
    {
        return strtolower(trim(preg_replace('/[^A-Za-z0-9-]+/', $char, $title)));
    }

    /**
     * Compreuba si key esta en set
     * @param array $key La key a buscar
     * @param array $set Conjunto donde buscar
     */
    public function __in_array($key, $set)
    {
        $exists = false;
        list($tag, $class, $method) = $key;

        $key1 = json_encode([$tag, [$class, $method]]);
        $key2 = json_encode([$tag, sprintf('%1$s::%2$s', $class, $method)]);

        foreach ($set as $value) {
            $tag = $value[0];
            list($class, $method) = is_array($value[1]) ? $value[1] : explode('::', $value[1]);

            $val1 = json_encode([$tag, [$class, $method]]);
            $val2 = json_encode([$tag, sprintf('%1$s::%2$s', $class, $method)]);

            if ((md5($key1) === md5($val1)) || (md5($key2) === md5($val2))) {
                $exists = true;
                break;
            }
        }

        return $exists;
    }

    /**
     * devuelve una instancia de la clase Config llamada dinámicamente
     * (solo proyectos v1 con src/Config.php de propiedades públicas)
     */
    public function newConfig()
    {
        $classConfig = sprintf('%1$s\Config', $this->getNamespace());
        return new $classConfig();
    }

    /**
     * True cuando el proyecto usa la estructura modular config/*.php (v2).
     */
    public function usesModularConfig(): bool
    {
        return is_dir($this->paths['config_dir']);
    }

    /**
     * Encola un fragmento de configuración: config/{key}.php (v2) o la
     * propiedad legacy de src/Config.php (v1).
     *
     * @param string $key            archivo config (sin .php), p.ej. 'actions'
     * @param string $elementCode    código del elemento, sin coma final
     * @param string $legacyProperty propiedad v1 (p.ej. '$add_action')
     */
    protected function enqueueToConfig(string $key, string $elementCode, string $legacyProperty, $output = null): bool
    {
        if ($this->usesModularConfig()) {
            $file = $this->paths['config_dir'] . '/' . $key . '.php';
            if (!is_file($file)) {
                file_put_contents($file, "<?php\n\nreturn [\n];\n");
            }
            $ok = \Antonella\Classes\ConfigEditor::appendToReturnArray($file, $elementCode);
            if ($output) {
                $output->writeln($ok
                    ? "<success>✅ Entrada añadida a config/{$key}.php</success>"
                    : "<error>❌ No se pudo escribir en config/{$key}.php</error>");
            }
            return $ok;
        }

        $file = $this->paths['config']; // src/Config.php (v1)
        $ok = is_file($file)
            && \Antonella\Classes\ConfigEditor::appendToPropertyArray($file, $legacyProperty, $elementCode);
        if ($output) {
            $output->writeln($ok
                ? "<success>✅ Entrada añadida a src/Config.php ({$legacyProperty})</success>"
                : "<error>❌ No se pudo escribir en src/Config.php</error>");
        }
        return $ok;
    }

    /**
     * Comprueba si un método existe en un controller del proyecto SIN cargarlo.
     * La reflexión/autoload de artefactos es imposible en la consola: llevan el
     * guard ABSPATH de acceso directo, que mataría este proceso al incluirlos.
     * Se parsea el archivo estáticamente con el tokenizer.
     */
    protected function methodExistsInArtifact(string $class, string $method): bool
    {
        $parts = explode(chr(92), $class);
        $name = end($parts);
        $file = $this->getDirBase() . '/src/Controllers/' . $name . '.php';
        if (!is_file($file)) {
            return false;
        }
        $tokens = token_get_all((string) file_get_contents($file));
        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            if (!is_array($tokens[$i]) || $tokens[$i][0] !== T_FUNCTION) {
                continue;
            }
            for ($j = $i + 1; $j < $count; $j++) {
                if (is_array($tokens[$j]) && in_array($tokens[$j][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                    continue;
                }
                if (is_array($tokens[$j]) && $tokens[$j][0] === T_STRING && $tokens[$j][1] === $method) {
                    return true;
                }
                break;
            }
        }
        return false;
    }

}
