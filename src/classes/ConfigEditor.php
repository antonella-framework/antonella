<?php

namespace Antonella\Classes;

/**
 * Token-based editor for PHP config files.
 *
 * Safely appends elements to:
 *   - `return [ ... ];` arrays (v2 modular config/*.php files)
 *   - `public $prop = [ ... ];` properties (legacy v1 src/Config.php)
 *
 * Uses the PHP tokenizer so brackets inside strings/comments never break
 * the structure matching.
 */
final class ConfigEditor
{
    /**
     * Append $elementCode as a new item of the top-level `return [ ... ];`
     * array of a config file. The element code must NOT include the trailing
     * comma (it is added automatically).
     *
     * @return bool false when no `return [` array was found
     */
    public static function appendToReturnArray(string $file, string $elementCode): bool
    {
        if (!is_file($file)) {
            return false;
        }
        $code = (string) file_get_contents($file);
        $tokens = token_get_all($code);

        // Locate: T_RETURN ... '['
        $pos = self::findReturnArrayOpen($tokens);
        if ($pos === null) {
            return false;
        }

        // Match the closing ']' of that array
        $close = self::matchBracket($tokens, $pos, '[', ']');
        if ($close === null) {
            return false;
        }

        $insertAt = $tokens[$close][2] ?? null; // line of the closing bracket
        $newCode = self::spliceBeforeToken($code, $tokens, $close, "    {$elementCode},\n");

        return file_put_contents($file, $newCode) !== false;
    }

    /**
     * Append $elementCode to a `public|protected|var $prop = [ ... ];`
     * property (legacy v1 Config.php support).
     *
     * @return bool false when the property array was not found
     */
    public static function appendToPropertyArray(string $file, string $property, string $elementCode): bool
    {
        if (!is_file($file)) {
            return false;
        }
        $code = (string) file_get_contents($file);
        $tokens = token_get_all($code);

        $propPos = null;
        foreach ($tokens as $i => $token) {
            if (is_array($token) && $token[0] === T_VARIABLE && $token[1] === $property) {
                // find '=' then '[' after this variable
                $j = $i + 1;
                while (isset($tokens[$j]) && is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) {
                    $j++;
                }
                if (($tokens[$j] ?? null) !== '=') {
                    continue;
                }
                $j++;
                while (isset($tokens[$j]) && is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) {
                    $j++;
                }
                if (($tokens[$j] ?? null) === '[') {
                    $propPos = $j;
                    break;
                }
                // array() syntax
                if (is_array($tokens[$j] ?? null) && $tokens[$j][0] === T_ARRAY) {
                    $j++;
                    while (isset($tokens[$j]) && is_array($tokens[$j]) && $tokens[$j][0] === T_WHITESPACE) {
                        $j++;
                    }
                    if (($tokens[$j] ?? null) === '(') {
                        $propPos = $j;
                        $close = self::matchBracket($tokens, $propPos, '(', ')');
                        if ($close !== null) {
                            $newCode = self::spliceBeforeToken($code, $tokens, $close, "        {$elementCode},\n");
                            return file_put_contents($file, $newCode) !== false;
                        }
                    }
                }
            }
        }

        if ($propPos === null) {
            return false;
        }

        $close = self::matchBracket($tokens, $propPos, '[', ']');
        if ($close === null) {
            return false;
        }

        $newCode = self::spliceBeforeToken($code, $tokens, $close, "        {$elementCode},\n");
        return file_put_contents($file, $newCode) !== false;
    }

    /**
     * Read a `return [...]` config file and return its array.
     *
     * @return array<mixed>
     */
    public static function readArray(string $file): array
    {
        if (!is_file($file)) {
            return [];
        }
        $data = include $file;
        return is_array($data) ? $data : [];
    }

    // ------------------------------------------------------------------

    /** @param array<int,mixed> $tokens */
    private static function findReturnArrayOpen(array $tokens): ?int
    {
        $count = count($tokens);
        for ($i = 0; $i < $count; $i++) {
            $t = $tokens[$i];
            if (!is_array($t) || $t[0] !== T_RETURN) {
                continue;
            }
            for ($j = $i + 1; $j < $count; $j++) {
                $n = $tokens[$j];
                if (is_array($n) && in_array($n[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                    continue;
                }
                return $n === '[' ? $j : null; // only `return [` supported
            }
        }
        return null;
    }

    /**
     * Given the index of an opening bracket token, return the index of its
     * matching closing bracket (strings/comments are single tokens already).
     *
     * @param array<int,mixed> $tokens
     */
    private static function matchBracket(array $tokens, int $open, string $openCh, string $closeCh): ?int
    {
        $depth = 0;
        $count = count($tokens);
        for ($i = $open; $i < $count; $i++) {
            $t = $tokens[$i];
            $ch = is_array($t) ? $t[1] : $t;
            if ($ch === $openCh) {
                $depth++;
            } elseif ($ch === $closeCh) {
                $depth--;
                if ($depth === 0) {
                    return $i;
                }
            }
        }
        return null;
    }

    /**
     * Insert $snippet right before the token at index $idx of $code.
     *
     * @param array<int,mixed> $tokens
     */
    private static function spliceBeforeToken(string $code, array $tokens, int $idx, string $snippet): string
    {
        // Byte offset of the token = sum of lengths of previous tokens.
        $offset = 0;
        for ($i = 0; $i < $idx; $i++) {
            $t = $tokens[$i];
            $offset += strlen(is_array($t) ? $t[1] : $t);
        }
        return substr($code, 0, $offset) . $snippet . substr($code, $offset);
    }
}
