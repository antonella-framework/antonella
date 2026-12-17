<?php

namespace Antonella\Classes;

/**
 * Token-based namespace rewriter.
 *
 * Replaces a PHP namespace prefix safely using the tokenizer instead of a
 * global str_replace, which could corrupt strings like INFORMATION_SCHEMA
 * or CHARSET that contain the old namespace as a substring.
 *
 * Rewrites:
 *   - namespace declarations and use statements (T_NAME_* / T_STRING tokens)
 *   - qualified names in code (CH\Foo\Bar -> New\Foo\Bar)
 *   - string literals containing 'Old\\Class' callback references
 *
 * Skips comments/docblocks and plain strings without the namespace prefix.
 */
final class NamespaceRewriter
{
    /**
     * Rewrite a file in place. Returns true when content changed.
     */
    public static function rewriteFile(string $file, string $old, string $new): bool
    {
        $code = (string) file_get_contents($file);
        $result = self::rewriteCode($code, $old, $new);
        if ($result !== $code) {
            file_put_contents($file, $result);
            return true;
        }
        return false;
    }

    public static function rewriteCode(string $code, string $old, string $new): string
    {
        $old = trim($old, '\\');
        $new = trim($new, '\\');
        if ($old === '' || $old === $new) {
            return $code;
        }

        $tokens = token_get_all($code);
        $out = '';

        foreach ($tokens as $token) {
            if (!is_array($token)) {
                $out .= $token;
                continue;
            }

            [$id, $text] = $token;

            // Name tokens vary by PHP version (T_NAME_PARTIAL was dropped);
            // match anything that carries a qualified/unqualified name.
            if (in_array($id, [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE], true)) {
                $out .= self::replacePrefix($text, $old, $new);
                continue;
            }

            // Single-quoted literals and the literal chunks of interpolated
            // "…{$x}…" strings (and heredocs) both get literal replacement.
            if (in_array($id, [T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE], true)) {
                $out .= self::replaceInLiteral($text, $old, $new);
                continue;
            }

            $out .= $text;
        }

        return $out;
    }

    /**
     * Replace `Old` or `Old\Something` prefix in a name token.
     */
    private static function replacePrefix(string $text, string $old, string $new): string
    {
        $bare = ltrim($text, '\\');
        $prefix = str_starts_with($text, '\\') ? '\\' : '';

        if ($bare === $old) {
            return $prefix . $new;
        }
        if (str_starts_with($bare, $old . '\\')) {
            return $prefix . $new . substr($bare, strlen($old));
        }
        return $text;
    }

    /**
     * Replace 'Old\\Class' / "Old\\Class" occurrences inside string literals.
     */
    private static function replaceInLiteral(string $text, string $old, string $new): string
    {
        // In single-quoted literals a backslash is written as \\ inside the
        // source; cover both the escaped (\\\\) and raw (\\) spellings.
        $result = str_replace($old . '\\\\', $new . '\\\\', $text);
        $result = str_replace($old . '\\', $new . '\\', $result);
        return $result;
    }
}
