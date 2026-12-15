<?php

namespace Antonella\Audit;

/**
 * A single audit finding: severity + location + human message.
 */
final class Finding
{
    public const ERROR   = 'ERROR';
    public const WARNING = 'WARNING';
    public const INFO    = 'INFO';

    public function __construct(
        public readonly string $severity,
        public readonly string $file,
        public readonly int $line,
        public readonly string $code,
        public readonly string $message,
    ) {
    }
}
