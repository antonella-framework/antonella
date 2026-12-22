<?php

namespace Antonella\Tests;

use Antonella\Audit\Finding;
use Antonella\Audit\GuardFixer;
use Antonella\Audit\StaticAuditor;
use PHPUnit\Framework\TestCase;

final class GuardFixerTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/ant-guard-' . uniqid();
        mkdir($this->dir . '/src', 0777, true);
    }

    private function write(string $rel, string $code): string
    {
        $path = $this->dir . '/' . $rel;
        @mkdir(dirname($path), 0777, true);
        file_put_contents($path, $code);
        return $path;
    }

    public function testInsertsGuardAfterNamespace(): void
    {
        $path = $this->write('src/Foo.php', "<?php\nnamespace My\Plugin;\n\nclass Foo {}\n");
        $this->assertTrue((new GuardFixer())->fixFile($path));
        $code = file_get_contents($path);
        $this->assertStringContainsString("namespace My\Plugin;", $code);
        // Guard must come AFTER the namespace (PHP requires namespace first)
        $this->assertGreaterThan(
            strpos($code, 'namespace My\Plugin;'),
            strpos($code, GuardFixer::GUARD)
        );
        $this->assertTrue((bool) shell_exec('php -l ' . escapeshellarg($path) . ' 2>&1'));
    }

    public function testInsertsGuardAfterOpenTagWhenNoNamespace(): void
    {
        $path = $this->write('src/loose.php', "<?php\n\$x = 1;\n");
        $this->assertTrue((new GuardFixer())->fixFile($path));
        $code = file_get_contents($path);
        $this->assertStringContainsString(GuardFixer::GUARD, $code);
        $this->assertLessThan(strpos($code, '$x'), strpos($code, GuardFixer::GUARD));
    }

    public function testSkipsAlreadyGuardedFiles(): void
    {
        $path = $this->write('src/Ok.php', "<?php\ndefined('ABSPATH') or exit;\nclass Ok {}\n");
        $this->assertFalse((new GuardFixer())->fixFile($path));
    }

    public function testFixedFileNoLongerFlagsInAudit(): void
    {
        $path = $this->write('src/Bare.php', "<?php\nnamespace X;\nclass Bare {}\n");
        $before = (new StaticAuditor())->audit($this->dir);
        $this->assertNotEmpty(array_filter($before, fn (Finding $f) => $f->code === 'ABSPATH_GUARD'));
        (new GuardFixer())->fixFile($path);
        $after = (new StaticAuditor())->audit($this->dir);
        $this->assertEmpty(array_filter($after, fn (Finding $f) => $f->code === 'ABSPATH_GUARD'));
    }

    public function testConsoleCommandsAreExemptFromTheRule(): void
    {
        $this->write('src/Commands/DoStuff.php', "<?php\nnamespace X\Commands;\nclass DoStuff {}\n");
        $findings = (new StaticAuditor())->audit($this->dir);
        $this->assertEmpty(
            array_filter($findings, fn (Finding $f) => $f->code === 'ABSPATH_GUARD'),
            'src/Commands/* must not be flagged — the console loads them without WordPress'
        );
    }

    public function testModularConfigFilesAreExempt(): void
    {
        $this->write('config/actions.php', "<?php\nreturn [];\n");
        $findings = (new StaticAuditor())->audit($this->dir);
        $this->assertEmpty(array_filter($findings, fn (Finding $f) => $f->code === 'ABSPATH_GUARD'));
    }

    public function testHelpersAndLegacyConfigAreExempt(): void
    {
        $this->write('src/helpers.php', "<?php\nfunction my_helper() {}\n");
        $this->write('src/Config.php', "<?php\nnamespace X;\nclass Config {}\n");
        $this->write('src/Helpers/blade.php', "<?php\nif (!function_exists('view')) { function view() {} }\n");
        $findings = (new StaticAuditor())->audit($this->dir);
        $this->assertEmpty(array_filter($findings, fn (Finding $f) => $f->code === 'ABSPATH_GUARD'));
    }

    public function testExecutableSrcFileIsStillFlagged(): void
    {
        $this->write('src/Services/Bare.php', "<?php\nnamespace X\Services;\nclass Bare {}\n");
        $findings = (new StaticAuditor())->audit($this->dir);
        $errors = array_filter($findings, fn (Finding $f) => $f->code === 'ABSPATH_GUARD' && $f->severity === Finding::ERROR);
        $this->assertNotEmpty($errors);
    }

    public function test_inert_files_without_php_tag_produce_no_findings(): void
    {
        $blade = "@if(1==2)
<div>es verdad</div>
@endif
";
        $auditor = new \Antonella\Audit\StaticAuditor();
        $ref = new \ReflectionMethod($auditor, 'auditFile');
        $ref->setAccessible(true);
        $findings = $ref->invoke($auditor, $blade, 'resources/views/index.blade.php');
        $this->assertSame([], $findings, 'blade templates without <?php tags must not be flagged');
    }
}
