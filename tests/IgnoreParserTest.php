<?php

namespace Antonella\Tests;

use Antonella\Build\IgnoreParser;
use PHPUnit\Framework\TestCase;

final class IgnoreParserTest extends TestCase
{
    private function parser(string $rules): IgnoreParser
    {
        return IgnoreParser::fromString($rules);
    }

    public function testBareNameMatchesAnyLevel(): void
    {
        $p = $this->parser("node_modules");
        $this->assertTrue($p->ignores('node_modules', true));
        $this->assertTrue($p->ignores('a/b/node_modules', true));
        $this->assertTrue($p->ignores('node_modules/x/y.js'));
        $this->assertFalse($p->ignores('src/node_modules_extra'));
    }

    public function testCommentsAndEmptyLinesSkipped(): void
    {
        $p = $this->parser("# comment\n\nfoo.txt\n");
        $this->assertTrue($p->ignores('foo.txt'));
        $this->assertFalse($p->ignores('bar.txt'));
    }

    public function testWildcardStar(): void
    {
        $p = $this->parser("*.log");
        $this->assertTrue($p->ignores('debug.log'));
        $this->assertTrue($p->ignores('var/debug.log'));
        $this->assertFalse($p->ignores('debug.logs'));
    }

    public function testDoubleStar(): void
    {
        $p = $this->parser("dev/**");
        $this->assertTrue($p->ignores('dev/a/b/c.php'));
        $this->assertTrue($p->ignores('dev/x'));
        $this->assertFalse($p->ignores('src/dev/x'));
    }

    public function testDirectoryRuleIgnoresContents(): void
    {
        $p = $this->parser("tests/");
        $this->assertTrue($p->ignores('tests', true));
        $this->assertTrue($p->ignores('tests/smoke.php'));
        $this->assertFalse($p->ignores('tests', false)); // root file named 'tests'
    }

    public function testAnchoredSlash(): void
    {
        $p = $this->parser("/build/");
        $this->assertTrue($p->ignores('build', true));
        $this->assertFalse($p->ignores('src/build', true));
    }

    public function testNegationLastRuleWins(): void
    {
        $p = $this->parser("*.log\n!keep.log");
        $this->assertTrue($p->ignores('debug.log'));
        $this->assertFalse($p->ignores('keep.log'));
    }
}
