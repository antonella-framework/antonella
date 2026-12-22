<?php

namespace Antonella\Audit;

/**
 * Offline static audit for Antonella plugins.
 *
 * Heuristic line/token scans over the production PHP sources (everything in
 * the project except vendor/, dev/, tests/, node_modules/). Complements —
 * does not replace — the WP-CLI Plugin Check run inside Docker.
 *
 * Rules:
 *  ERROR   missing ABSPATH guard, echo/print of superglobals, eval/exec family,
 *          unprepared $wpdb queries with interpolation
 *  WARNING superglobal reads without sanitization on the same line,
 *          state writes (update_option/wp_insert_post/…) in a file with no
 *          nonce/capability check
 *  INFO    top-level functions outside classes (OOP encapsulation)
 */
final class StaticAuditor
{
    private const SKIP_DIRS = ['vendor', 'node_modules', 'dev', 'tests', 'docker', '.git', '.idea', '.vscode'];

    /**
     * Files intentionally unguarded — the ABSPATH rule must not flag them.
     * They are loaded by the console/composer outside WordPress, so a guard
     * would kill legitimate uses; they only define functions/data, never
     * execute logic at load time.
     */
    private const ABSPATH_EXEMPT = [
        '#^src/Commands/#',            // console commands — loaded by the CLI without WP
        '#^src/helpers\.php$#',        // composer files-autoload
        '#^helpers\.php$#',            // v1 layout
        '#^src/Helpers/blade\.php$#',  // conditional view() definition
        '#^src/Config\.php$#',         // v1 legacy — the console instantiates it to read config
        '#^config/.*\.php$#',          // v2 modular config — data-only arrays
    ];

    private const SANITIZERS = [
        'sanitize_text_field', 'sanitize_textarea_field', 'sanitize_title', 'sanitize_key',
        'sanitize_email', 'sanitize_file_name', 'sanitize_user', 'sanitize_html_class',
        'absint', 'intval', 'floatval', 'esc_attr', 'esc_html', 'esc_url', 'esc_sql',
        'wp_unslash', 'stripslashes_deep', 'filter_input', 'filter_var', 'wp_kses',
        'rest_sanitize', 'sanitize_term', 'wp_parse_id_list', 'map_deep',
        // Antonella framework's own sanitizers
        'sanitize_input', 'sanitize_array',
    ];

    private const NONCE_CAPABILITY = [
        'wp_verify_nonce', 'check_admin_referer', 'current_user_can', 'wp_nonce',
        'permission_callback', 'wp_create_nonce',
    ];

    private const WRITE_CALLS = [
        'update_option', 'add_option', 'delete_option', 'wp_insert_post', 'wp_update_post',
        'wp_delete_post', 'wp_insert_user', 'update_user_meta', 'update_post_meta',
        'add_post_meta', 'delete_post_meta', 'set_transient',
    ];

    /**
     * @return Finding[]
     */
    public function audit(string $projectDir): array
    {
        $findings = [];
        foreach ($this->phpFiles($projectDir) as $file) {
            $rel = ltrim(substr($file, strlen($projectDir)), DIRECTORY_SEPARATOR);
            // Freshly-written files can be momentarily locked by an AV scan.
            $code = false;
            for ($attempt = 0; $attempt < 3; $attempt++) {
                $code = @file_get_contents($file);
                if ($code !== false) {
                    break;
                }
                usleep(50_000);
            }
            if ($code === false) {
                continue;
            }
            $findings = array_merge($findings, $this->auditFile($code, str_replace('\\', '/', $rel)));
        }
        return $findings;
    }

    /**
     * @return \Generator<int, string>
     */
    private function phpFiles(string $root): \Generator
    {
        $it = new \RecursiveIteratorIterator(
            new \RecursiveCallbackFilterIterator(
                new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
                function ($current) {
                    return !$current->isDir() || !in_array($current->getFilename(), self::SKIP_DIRS, true);
                }
            )
        );
        foreach ($it as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                yield $file->getPathname();
            }
        }
    }

    /**
     * True only for an actual `defined('ABSPATH')`/`defined('WPINC')` guard
     * construct — merely *using* the constant in a path does not protect.
     */
    private function hasGuard(string $code): bool
    {
        return (bool) preg_match("/defined\s*\(\s*['\"](ABSPATH|WPINC)['\"]\s*\)/", $code);
    }

    private function isAbspathExempt(string $rel): bool
    {
        $rel = str_replace('\\', '/', $rel);
        foreach (self::ABSPATH_EXEMPT as $pattern) {
            if (preg_match($pattern, $rel)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @return Finding[]
     */
    private function auditFile(string $code, string $rel): array
    {
        $findings = [];

        // Files without an opening PHP tag (Blade templates, pure markup)
        // cannot execute anything when hit directly — they are inert text,
        // so none of the executable-code checks apply.
        if (!str_contains($code, '<?php')) {
            return $findings;
        }

        $lines = explode("\n", $code);

        // 1. ABSPATH guard — files with executable code should bail if loaded
        // directly. Data files (`return […]` configs) are WARNING; the WP
        // "silence is golden" index.php placeholder IS the guard (skip).
        if (!$this->isAbspathExempt($rel) && !$this->hasGuard($code)) {
            $body = preg_replace('/\/\*[\s\S]*?\*\/|\/\/[^\n]*/', '', $code);
            $body = trim((string) preg_replace('/<\?php|\?>/', '', (string) $body));
            if ($body === '' || $body === 'exit;' || str_starts_with($body, 'exit')) {
                // placeholder guard file — nothing to protect
            } elseif (str_starts_with($body, 'return')) {
                $findings[] = new Finding(Finding::WARNING, $rel, 1, 'ABSPATH_GUARD', 'Data file loaded directly returns its array — add an ABSPATH guard for defense in depth.');
            } else {
                $findings[] = new Finding(Finding::ERROR, $rel, 1, 'ABSPATH_GUARD', 'Missing ABSPATH guard — file can be loaded directly from the web.');
            }
        }

        // 2. Whole-file aggregates.
        $hasNonceCheck = $this->matchesAny($code, self::NONCE_CAPABILITY);
        $sanAlt = implode('|', array_map('preg_quote', self::SANITIZERS));

        foreach ($lines as $i => $line) {
            $n = $i + 1;
            $trim = trim($line);
            if ($trim === '' || str_starts_with($trim, '//') || str_starts_with($trim, '*')) {
                continue;
            }

            // 3. Superglobal reads without sanitization on the same line.
            if (preg_match('/\$_(GET|POST|REQUEST|COOKIE|SERVER)\b/', $line)
                && !preg_match('/(' . $sanAlt . ')\s*\(/', $line)) {
                $findings[] = new Finding(Finding::WARNING, $rel, $n, 'UNSANITIZED_INPUT', 'Superglobal read without a sanitizing call on the same line.');
            }

            // 4. Direct output of user input.
            if (preg_match('/\b(echo|print)\b[^;]*\$_(GET|POST|REQUEST|COOKIE)\b/', $line)
                && !preg_match('/(esc_|wp_kses)/', $line)) {
                $findings[] = new Finding(Finding::ERROR, $rel, $n, 'UNESCAPED_OUTPUT', 'echo/print of request data without escaping.');
            }

            // 5. Dangerous calls.
            if (preg_match('/\b(eval|assert)\s*\(/', $line)) {
                $findings[] = new Finding(Finding::ERROR, $rel, $n, 'DANGEROUS_CALL', 'eval()/assert() must never ship in plugin code.');
            } elseif (preg_match('/\b(shell_exec|passthru|system|proc_open|popen)\s*\(/', $line)) {
                $findings[] = new Finding(Finding::ERROR, $rel, $n, 'DANGEROUS_CALL', 'OS command execution detected in plugin code.');
            }

            // 6. Unprepared $wpdb queries: ->query()/->get_* with interpolation or concat.
            // Documented intentional exceptions (phpcs:ignore / esc_sql'd DDL
            // identifiers in the preceding lines) are suppressed.
            $context = implode("\n", array_slice($lines, max(0, $i - 3), 4));
            if (preg_match('/\$wpdb->\s*(query|get_results|get_row|get_var|get_col)\s*\(/', $line)
                && !str_contains($line, 'prepare(')
                && (preg_match('/\.\s*\$|\{\$|"\s*\.\s*/', $line))) {
                if (str_contains($context, 'phpcs:ignore') || str_contains($context, 'esc_sql(')) {
                    $findings[] = new Finding(Finding::INFO, $rel, $n, 'UNPREPARED_QUERY', 'wpdb query uses manual escaping — documented as intentional; verify identifiers are escaped.');
                } else {
                    $findings[] = new Finding(Finding::ERROR, $rel, $n, 'UNPREPARED_QUERY', 'wpdb query looks interpolated/concatenated — use $wpdb->prepare().');
                }
            }

            // 7. State writes in a file with no nonce/capability verification.
            if (!$hasNonceCheck && $this->matchesAny($line, self::WRITE_CALLS)) {
                $findings[] = new Finding(Finding::WARNING, $rel, $n, 'NO_NONCE_OR_CAPABILITY', 'Write call in a file with no nonce/capability check detected.');
            }

            // 7b. OOP encapsulation violations: reflection-based access to
            // private/protected members bypasses the class contract.
            if (preg_match('/->setAccessible\s*\(\s*true\s*\)/', $line)
                || preg_match('/Reflection(Property|Method)\s*\(/', $line)) {
                $findings[] = new Finding(Finding::WARNING, $rel, $n, 'ENCAPSULATION_BREAK', 'Reflection access to non-public members — use the class public API.');
            }

            // 8. Top-level procedural functions (OOP encapsulation).
            if (!str_contains($code, 'class ') && preg_match('/^function\s+\w+\s*\(/', $trim)) {
                $findings[] = new Finding(Finding::INFO, $rel, $n, 'PROCEDURAL_FUNCTION', 'Top-level function in a class-less file — consider moving it into a class/service.');
            }
        }

        return $findings;
    }

    private function matchesAny(string $haystack, array $needles): bool
    {
        foreach ($needles as $needle) {
            if (str_contains($haystack, $needle)) {
                return true;
            }
        }
        return false;
    }
}
