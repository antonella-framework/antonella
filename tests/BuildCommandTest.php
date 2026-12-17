<?php

namespace Antonella\Tests;

use Antonella\Application;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class BuildCommandTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/ant-build-' . uniqid();
        mkdir($this->dir . '/src/Commands', 0777, true);
        mkdir($this->dir . '/tests', 0777, true);
        mkdir($this->dir . '/config', 0777, true);
        file_put_contents($this->dir . '/plugin.php', "<?php\n/* Plugin Name: Fixture */\n");
        file_put_contents($this->dir . '/src/Init.php', "<?php\nnamespace Fx;\n");
        file_put_contents($this->dir . '/src/Commands/DevOnly.php', "<?php\n// dev tooling\n");
        file_put_contents($this->dir . '/tests/smoke.php', "<?php\n// tests\n");
        file_put_contents($this->dir . '/config/app.php', "<?php\nreturn [];\n");
        file_put_contents($this->dir . '/.antonellaignore', "tests/\nsrc/Commands/\nsecret.txt\n");
        file_put_contents($this->dir . '/secret.txt', 'nope');
    }

    public function testBuildZipExcludesIgnoredAndDevPaths(): void
    {
        $app = new Application($this->dir);
        $tester = new CommandTester($app->find('build'));
        $status = $tester->execute([]);

        $this->assertSame(0, $status, $tester->getDisplay());
        $zip = $this->dir . '/' . basename($this->dir) . '.zip';
        $this->assertFileExists($zip);

        $archive = new \ZipArchive();
        $archive->open($zip);
        $names = [];
        for ($i = 0; $i < $archive->numFiles; $i++) {
            $names[] = $archive->statIndex($i)['name'];
        }
        $archive->close();

        $slug = basename($this->dir);
        $this->assertContains($slug . '/plugin.php', $names);
        $this->assertContains($slug . '/src/Init.php', $names);
        $this->assertContains($slug . '/config/app.php', $names);
        $this->assertNotContains($slug . '/tests/smoke.php', $names);
        $this->assertNotContains($slug . '/src/Commands/DevOnly.php', $names);
        $this->assertNotContains('secret.txt', $names);
        $this->assertNotContains('.antonellaignore', $names);
    }

    public function testStrictFailsOnOrphanCode(): void
    {
        file_put_contents($this->dir . '/src/Debug.php', "<?php\ndd(\$x);\n");

        $app = new Application($this->dir);
        $tester = new CommandTester($app->find('build'));
        $status = $tester->execute(['--strict' => true]);

        $this->assertSame(1, $status);
        $this->assertStringContainsString('dev-code findings', $tester->getDisplay());
    }

    public function testMakeupAliasResolvesToBuild(): void
    {
        $app = new Application($this->dir);
        $this->assertSame('build', $app->find('makeup')->getName());
    }

    public function testIgnoreInitCreatesFile(): void
    {
        unlink($this->dir . '/.antonellaignore');
        $app = new Application($this->dir);
        $tester = new CommandTester($app->find('ignore:init'));
        $tester->execute([]);

        $this->assertFileExists($this->dir . '/.antonellaignore');
        // Second run refuses to overwrite
        $status = $tester->execute([]);
        $this->assertSame(1, $status);
    }
}
