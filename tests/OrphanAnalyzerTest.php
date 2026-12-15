<?php

namespace Antonella\Tests;

use Antonella\Build\OrphanAnalyzer;
use PHPUnit\Framework\TestCase;

final class OrphanAnalyzerTest extends TestCase
{
    public function testDetectsDevNamespaceReferences(): void
    {
        $analyzer = new OrphanAnalyzer();
        $findings = $analyzer->analyzeCode(<<<'PHP'
            <?php
            use Symfony\Component\Console\Application;
            use Antonella\Commands\BaseCommand;
            class Foo extends BaseCommand {}
            PHP);

        // The two `use` imports flag; a bare `extends BaseCommand` is just a
        // short class name, not a dev-namespace reference.
        $this->assertCount(2, $findings);
        $this->assertStringContainsString('Symfony\Component\Console', $findings[0]['message']);
    }

    public function testDetectsDebugCalls(): void
    {
        $analyzer = new OrphanAnalyzer();
        $findings = $analyzer->analyzeCode(<<<'PHP'
            <?php
            dd($x);
            dump($y);
            var_dump($z);
            PHP);

        $this->assertCount(3, $findings);
    }

    public function testCleanCodeHasNoFindings(): void
    {
        $analyzer = new OrphanAnalyzer();
        $findings = $analyzer->analyzeCode(<<<'PHP'
            <?php
            namespace CH\Controllers;
            class Foo { public function bar() { return esc_html('x'); } }
            PHP);

        $this->assertSame([], $findings);
    }

    public function testStringMentionsAreNotFindings(): void
    {
        $analyzer = new OrphanAnalyzer();
        // 'dd' inside a string/comment is not a call -> no finding
        $findings = $analyzer->analyzeCode(<<<'PHP'
            <?php
            $x = 'use dd() for debugging';
            // PHPUnit\Tests\Foo reference in comment
            PHP);

        $this->assertSame([], $findings);
    }
}
