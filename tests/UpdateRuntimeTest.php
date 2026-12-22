<?php

namespace Antonella\Tests;

use Antonella\Application;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class UpdateRuntimeTest extends TestCase
{
    private string $dir;
    private string $source;
    private Application $app;

    protected function setUp(): void
    {
        // Plugin project fixture (Acme namespace).
        $this->dir = sys_get_temp_dir() . '/ant-upr-' . uniqid();
        mkdir($this->dir . '/src/Controllers', 0777, true);
        mkdir($this->dir . '/config', 0777, true);
        file_put_contents(
            $this->dir . '/composer.json',
            json_encode(['autoload' => ['psr-4' => ['Acme\\' => 'src/']]])
        );

        // Canonical framework source fixture (CH namespace).
        $this->source = sys_get_temp_dir() . '/ant-upr-src-' . uniqid();
        mkdir($this->source . '/src/Admin', 0777, true);
        mkdir($this->source . '/src/Models', 0777, true);
        mkdir($this->source . '/src/Services', 0777, true);

        file_put_contents(
            $this->source . '/src/Hooks.php',
            "<?php\n\nnamespace CH;\n\ndefined('ABSPATH') or exit;\n\nclass Hooks\n{\n    public static function version(): string { return 'new'; }\n}\n"
        );
        file_put_contents(
            $this->source . '/src/Admin/Admin.php',
            "<?php\n\nnamespace CH\\Admin;\n\nuse CH\\MenuIcon;\n\ndefined('ABSPATH') or exit;\n\nclass Admin {}\n"
        );
        file_put_contents(
            $this->source . '/src/helpers.php',
            "<?php\n\nif (!function_exists('config')) {\n    function config(\$key) { return \\CH\\Config::get(\$key); }\n}\n"
        );

        $this->app = new Application($this->dir);
    }

    private function runCommand(array $args = []): CommandTester
    {
        $tester = new CommandTester($this->app->find('update:runtime'));
        $tester->execute(array_merge(['--source' => $this->source, '--yes' => true], $args));
        return $tester;
    }

    public function testCopiesRuntimeWithRewrittenNamespace(): void
    {
        $tester = $this->runCommand();
        $this->assertSame(0, $tester->getStatusCode(), $tester->getDisplay());

        $hooks = (string) file_get_contents($this->dir . '/src/Hooks.php');
        $this->assertStringContainsString('namespace Acme;', $hooks);
        $this->assertStringNotContainsString('namespace CH;', $hooks);

        $admin = (string) file_get_contents($this->dir . '/src/Admin/Admin.php');
        $this->assertStringContainsString('namespace Acme\\Admin;', $admin);
        $this->assertStringContainsString('use Acme\\MenuIcon;', $admin);

        // helpers.php has no namespace declaration but its FQ references rewrite.
        $helpers = (string) file_get_contents($this->dir . '/src/helpers.php');
        $this->assertStringContainsString('\\Acme\\Config::get', $helpers);
        $this->assertStringNotContainsString('\\CH\\Config', $helpers);
    }

    public function testOutdatedRuntimeFileGetsUpdated(): void
    {
        file_put_contents(
            $this->dir . '/src/Hooks.php',
            "<?php\n\nnamespace Acme;\n\nclass Hooks\n{\n    public static function version(): string { return 'old'; }\n}\n"
        );

        $this->runCommand();

        $hooks = (string) file_get_contents($this->dir . '/src/Hooks.php');
        $this->assertStringContainsString("return 'new'", $hooks);
        $this->assertStringContainsString('namespace Acme;', $hooks);
    }

    public function testUserlandFilesAreNeverTouched(): void
    {
        $userland = "<?php\n\nnamespace Acme\\Controllers;\n\nclass GuitarController\n{\n    // user code marker\n}\n";
        file_put_contents($this->dir . '/src/Controllers/GuitarController.php', $userland);

        $this->runCommand();

        $this->assertSame($userland, (string) file_get_contents($this->dir . '/src/Controllers/GuitarController.php'));
    }

    public function testUpToDateRuntimeReportsNothingToDo(): void
    {
        $this->runCommand();
        $tester = $this->runCommand();
        $this->assertStringContainsString('up to date', $tester->getDisplay());
    }

    public function testDryRunWritesNothing(): void
    {
        $tester = $this->runCommand(['--dry-run' => true]);
        $this->assertStringContainsString('dry-run', $tester->getDisplay());
        $this->assertFileDoesNotExist($this->dir . '/src/Hooks.php');
    }
}
