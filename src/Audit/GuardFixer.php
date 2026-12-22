<?php

namespace Antonella\Audit;

/**
 * Auto-remediation for missing ABSPATH guards.
 *
 * Inserts `defined('ABSPATH') or exit;` in the only two positions that are
 * valid PHP: right after the `namespace` declaration when the file has one
 * (namespace must be the first statement), or right after the opening
 * `<?php` tag otherwise. Files that already reference ABSPATH are skipped.
 */
final class GuardFixer
{
    public const GUARD = "defined('ABSPATH') or exit;";

    /**
     * Fix a single file. Returns true when the guard was inserted,
     * false when the file already had one or could not be fixed safely.
     */
    public function fixFile(string $path): bool
    {
        $code = file_get_contents($path);
        if ($code === false || str_contains($code, 'ABSPATH')) {
            return false;
        }

        $lines = explode("\n", $code);
        $insertAt = null;

        foreach ($lines as $i => $line) {
            if (preg_match('/^\s*namespace\s+\S+\s*;/', $line)) {
                $insertAt = $i + 1;
                break;
            }
        }

        if ($insertAt === null) {
            // No namespace — insert after the opening <?php line, provided the
            // file starts with it (mixed HTML/PHP files are not safe to fix).
            if (!preg_match('/^\s*<\?php\s*$/', $lines[0] ?? '') && !preg_match('/^\s*<\?php\s/', $lines[0] ?? '')) {
                return false;
            }
            $insertAt = 1;
        }

        array_splice($lines, $insertAt, 0, ['', self::GUARD]);
        $result = implode("\n", $lines);

        return file_put_contents($path, $result) !== false;
    }

    /**
     * Fix every file in the list; returns the paths actually modified.
     *
     * @param string[] $paths
     * @return string[]
     */
    public function fixAll(array $paths): array
    {
        $fixed = [];
        foreach ($paths as $path) {
            if ($this->fixFile($path)) {
                $fixed[] = $path;
            }
        }
        return $fixed;
    }
}
