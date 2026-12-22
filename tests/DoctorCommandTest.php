<?php

namespace Antonella\Tests;

use Antonella\Application;
use Antonella\Audit\Finding;
use Antonella\Audit\PluginCheckRunner;
use Antonella\Audit\StaticAuditor;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class DoctorCommandTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/ant-doc-' . uniqid();
        mkdir($this->dir . '/src', 0777, true);
        file_put_contents($this->dir . '/composer.json', '{}');
    }

    private function write(string $rel, string $code): void
    {
        $path = $this->dir . '/' . $rel;
        @mkdir(dirname($path), 0777, true);
        file_put_contents($path, $code);
    }

    public function testCleanFileProducesNoErrors(): void
    {
        $this->write('src/Clean.php', "<?php\nif (!defined('ABSPATH')) { exit; }\nclass Clean {\n    public function boot(): void {\n        \$v = absint(\$_GET['id']);\n    }\n}\n");
        $findings = (new StaticAuditor())->audit($this->dir);
        $errors = array_filter($findings, fn (Finding $f) => $f->severity === Finding::ERROR);
        $this->assertCount(0, $errors);
    }

    public function testDetectsMissingAbspathGuard(): void
    {
        $this->write('src/Bare.php', "<?php\nclass Bare {}\n");
        $findings = (new StaticAuditor())->audit($this->dir);
        $this->assertContains('ABSPATH_GUARD', array_column($findings, 'code'));
    }

    public function testDetectsUnsanitizedAndUnescaped(): void
    {
        $this->write('src/Dirty.php', "<?php\n// ABSPATH ok?\nif (!defined('ABSPATH')) exit;\n\$x = \$_POST['name'];\necho \$_GET['q'];\n");
        $findings = (new StaticAuditor())->audit($this->dir);
        $codes = array_column($findings, 'code');
        $this->assertContains('UNSANITIZED_INPUT', $codes);
        $this->assertContains('UNESCAPED_OUTPUT', $codes);
    }

    public function testDetectsDangerousAndUnprepared(): void
    {
        $this->write('src/Evil.php', "<?php\ndefined('ABSPATH') or die;\neval(\$code);\n\$wpdb->query(\"DELETE FROM x WHERE id = {\$id}\");\n");
        $findings = (new StaticAuditor())->audit($this->dir);
        $codes = array_column($findings, 'code');
        $this->assertContains('DANGEROUS_CALL', $codes);
        $this->assertContains('UNPREPARED_QUERY', $codes);
    }

    public function testDetectsWriteWithoutNonce(): void
    {
        $this->write('src/Writer.php', "<?php\ndefined('ABSPATH') or die;\nupdate_option('k', \$_POST['v']);\n");
        $findings = (new StaticAuditor())->audit($this->dir);
        $this->assertContains('NO_NONCE_OR_CAPABILITY', array_column($findings, 'code'));
    }

    public function testSkipsVendorAndDev(): void
    {
        $this->write('vendor/pkg/Bad.php', "<?php\neval('x');\n");
        $this->write('dev/tools/Bad.php', "<?php\neval('x');\n");
        $this->write('src/Ok.php', "<?php\ndefined('ABSPATH') or die;\nclass Ok {}\n");
        $files = array_column((new StaticAuditor())->audit($this->dir), 'file');
        $this->assertEmpty(array_filter($files, fn ($f) => str_starts_with($f, 'vendor') || str_starts_with($f, 'dev')));
    }

    public function testDoctorCommandRunsAndStrictFailsOnErrors(): void
    {
        $this->write('src/Evil.php', "<?php\neval('x');\n");
        $tester = new CommandTester((new Application($this->dir))->find('doctor'));
        $this->assertSame(0, $tester->execute([]));
        $this->assertSame(1, $tester->execute(['--strict' => true]));
    }

    public function testDoctorCleanProjectPassesStrict(): void
    {
        $this->write('src/Ok.php', "<?php\ndefined('ABSPATH') or die;\nclass Ok {}\n");
        $tester = new CommandTester((new Application($this->dir))->find('doctor'));
        $this->assertSame(0, $tester->execute(['--strict' => true]));
    }

    public function testPluginCheckParsesJsonReport(): void
    {
        $m = new \ReflectionMethod(PluginCheckRunner::class, 'toFindings');
        $findings = $m->invoke(new PluginCheckRunner(), [
            'src/Foo.php' => [
                '10:5' => [['type' => 'ERROR', 'code' => 'trademark', 'message' => 'Bad name']],
                '22:1' => [['type' => 'WARNING', 'code' => 'escaping', 'message' => 'Escape this']],
            ],
        ]);
        $this->assertCount(2, $findings);
        $this->assertSame(Finding::ERROR, $findings[0]->severity);
        $this->assertSame(10, $findings[0]->line);
        $this->assertSame('trademark', $findings[0]->code);
    }

    public function testPluginCheckParsesFileBlocksFormat(): void
    {
        // plugin-check 2.x real output: one "FILE: <path>" + JSON-array block
        // per file, not a single JSON document.
        $raw = <<<OUT
        FILE: src/Foo.php
        [{"line":10,"column":5,"type":"ERROR","code":"trademark","message":"Bad name","docs":""},{"line":22,"column":1,"type":"WARNING","code":"escaping","message":"Escape this","docs":""}]

        FILE: src/Bar.php
        [{"line":3,"column":0,"type":"ERROR","code":"hidden_files","message":"Hidden files","docs":""}]
        OUT;

        $m = new \ReflectionMethod(PluginCheckRunner::class, 'parseFileBlocks');
        $findings = $m->invoke(new PluginCheckRunner(), $raw);

        $this->assertCount(3, $findings);
        $this->assertSame('src/Foo.php', $findings[0]->file);
        $this->assertSame(10, $findings[0]->line);
        $this->assertSame(Finding::ERROR, $findings[0]->severity);
        $this->assertSame('trademark', $findings[0]->code);
        $this->assertSame(Finding::WARNING, $findings[1]->severity);
        $this->assertSame('src/Bar.php', $findings[2]->file);
    }

    public function testPluginCheckMissingComposeReturnsError(): void
    {
        $res = (new PluginCheckRunner())->run($this->dir, 'slug');
        $this->assertNotNull($res['error']);
        $this->assertStringContainsString('docker-compose', $res['error']);
    }
}
