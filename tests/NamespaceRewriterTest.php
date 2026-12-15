<?php

namespace Antonella\Tests;

use Antonella\Classes\NamespaceRewriter;
use PHPUnit\Framework\TestCase;

final class NamespaceRewriterTest extends TestCase
{
    public function testRewritesNamespaceDeclaration(): void
    {
        $code = "<?php\nnamespace CH;\nuse CH\\Controllers\\Foo;\n";
        $out = NamespaceRewriter::rewriteCode($code, 'CH', 'Acme');
        $this->assertStringContainsString('namespace Acme;', $out);
        $this->assertStringContainsString('use Acme\\Controllers\\Foo;', $out);
    }

    public function testDoesNotCorruptSubstrings(): void
    {
        // 'CH' is a substring of INFORMATION_SCHEMA / CHARSET — the old
        // str_replace approach would corrupt these; tokens do not.
        $code = <<<'PHP'
            <?php
            namespace CH;
            $a = 'INFORMATION_SCHEMA';
            $b = 'UTF8_CHARSET';
            $c = CH\Install::run();
            PHP;
        $out = NamespaceRewriter::rewriteCode($code, 'CH', 'Acme');
        $this->assertStringContainsString('INFORMATION_SCHEMA', $out);
        $this->assertStringContainsString('UTF8_CHARSET', $out);
        $this->assertStringContainsString('Acme\\Install::run()', $out);
        $this->assertStringContainsString('namespace Acme;', $out);
    }

    public function testRewritesCallbackStringLiterals(): void
    {
        $code = <<<'PHP'
            <?php
            'cb' => 'CH\\Controllers\\Foo::bar',
            PHP;
        $out = NamespaceRewriter::rewriteCode($code, 'CH', 'Acme');
        $this->assertStringContainsString('Acme\\\\Controllers\\\\Foo::bar', $out);
    }

    public function testRewritesFullyQualifiedNames(): void
    {
        $code = "<?php\nnew \\CH\\Services\\Svc();\n";
        $out = NamespaceRewriter::rewriteCode($code, 'CH', 'Acme');
        $this->assertStringContainsString('new \\Acme\\Services\\Svc()', $out);
    }

    public function testUnrelatedCodeUnchanged(): void
    {
        $code = "<?php\nnamespace Acme;\n";
        $this->assertSame($code, NamespaceRewriter::rewriteCode($code, 'CH', 'Acme'));
    }
}
