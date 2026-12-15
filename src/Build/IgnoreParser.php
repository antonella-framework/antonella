<?php

namespace Antonella\Build;

/**
 * .gitignore-compatible ignore matcher for .antonellaignore.
 *
 * Supported syntax (same as git):
 *   # comment
 *   pattern            matches that name at any level (file or dir)
 *   dir/               matches a directory (its contents are skipped too)
 *   /anchored          only at project root
 *   with/slash         anchored to the project root
 *   * ? **             wildcards (** crosses directory levels)
 *   !pattern           re-includes a previously ignored path
 *
 * Rule order matters: the LAST matching rule wins.
 */
final class IgnoreParser
{
    /** @var array<int,array{regex:string,negate:bool,dirOnly:bool}> */
    private array $rules = [];

    public static function fromFile(string $path): self
    {
        $parser = new self();
        if (is_file($path)) {
            $parser->addLines((string) file_get_contents($path));
        }
        return $parser;
    }

    public static function fromString(string $content): self
    {
        $parser = new self();
        $parser->addLines($content);
        return $parser;
    }

    public function addLines(string $content): void
    {
        foreach (preg_split('/\r\n|\r|\n/', $content) as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $this->addPattern($line);
        }
    }

    public function addPattern(string $pattern): void
    {
        $negate = false;
        if (str_starts_with($pattern, '!')) {
            $negate = true;
            $pattern = substr($pattern, 1);
        }

        $dirOnly = str_ends_with($pattern, '/');
        // Leading '/' anchors to root before it is trimmed away.
        $anchored = str_starts_with($pattern, '/');
        $pattern = trim($pattern, '/');
        if (str_contains($pattern, '/')) {
            $anchored = true; // internal slash anchors too
        }

        if ($pattern === '') {
            return;
        }

        $this->rules[] = [
            'regex' => $this->compile($pattern, $anchored),
            'negate' => $negate,
            'dirOnly' => $dirOnly,
        ];
    }

    /**
     * Whether $path (relative, forward slashes) is ignored.
     */
    public function ignores(string $path, bool $isDir = false): bool
    {
        $path = str_replace('\\', '/', trim($path, '/'));
        $ignored = false;

        foreach ($this->rules as $rule) {
            // A dir-only rule ignores children via prefix match, but never a
            // root-level file that merely shares the directory name.
            if ($rule['dirOnly'] && !$isDir && !str_contains($path, '/')) {
                continue;
            }
            if (preg_match($rule['regex'], $path)) {
                $ignored = !$rule['negate'];
            }
        }

        return $ignored;
    }

    private function compile(string $pattern, bool $anchored): string
    {
        $regex = '';
        $len = strlen($pattern);

        for ($i = 0; $i < $len; $i++) {
            $c = $pattern[$i];
            if ($c === '*') {
                if (($pattern[$i + 1] ?? '') === '*') {
                    $regex .= '.*';
                    $i++;
                    if (($pattern[$i + 1] ?? '') === '/') {
                        $i++; // '**/' consumes the slash itself
                    }
                } else {
                    $regex .= '[^/]*';
                }
            } elseif ($c === '?') {
                $regex .= '[^/]';
            } else {
                $regex .= preg_quote($c, '#');
            }
        }

        $prefix = $anchored ? '^' : '(?:^|.*/)';
        return '#' . $prefix . $regex . '(?:/.*)?$#';
    }
}
