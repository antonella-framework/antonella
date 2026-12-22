<?php

namespace Antonella\Tests;

use Antonella\Application;
use Antonella\Classes\ConfigEditor;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

final class GeneratorsTest extends TestCase
{
    private string $dir;
    private Application $app;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/ant-gen-' . uniqid();
        mkdir($this->dir . '/config', 0777, true);
        mkdir($this->dir . '/src/Controllers', 0777, true);
        file_put_contents(
            $this->dir . '/composer.json',
            json_encode(['autoload' => ['psr-4' => ['Acme\\' => 'src/']]])
        );
        foreach (['actions', 'filters', 'shortcodes', 'cpt', 'blocks', 'taxonomies', 'options'] as $f) {
            file_put_contents($this->dir . "/config/{$f}.php", "<?php\n\nreturn [\n];\n");
        }
        $this->app = new Application($this->dir);
    }

    public function testConfigEditorAppendsToReturnArray(): void
    {
        $file = $this->dir . '/config/actions.php';
        $this->assertTrue(ConfigEditor::appendToReturnArray($file, "['init', ['X', 'y'], 10, 1]"));
        $this->assertTrue(ConfigEditor::appendToReturnArray($file, "['x', 'strlen']"));

        $data = include $file;
        $this->assertCount(2, $data);
        $this->assertSame('init', $data[0][0]);
        $this->assertSame('strlen', $data[1][1]);
    }

    public function testConfigEditorAppendsToLegacyProperty(): void
    {
        $file = $this->dir . '/src/Config.php';
        file_put_contents($file, "<?php\nnamespace Acme;\nclass Config {\n    public \$add_action = [];\n}\n");
        $this->assertTrue(ConfigEditor::appendToPropertyArray($file, '$add_action', "['init', 'cb']"));
        $this->assertStringContainsString("['init', 'cb']", file_get_contents($file));
    }

    public function testAddActionEnqueueWritesModularConfig(): void
    {
        file_put_contents(
            $this->dir . '/src/Controllers/ExampleController.php',
            "<?php\nnamespace Acme\\Controllers;\nclass ExampleController {}\n"
        );
        $tester = new CommandTester($this->app->find('add:action'));
        $tester->execute(['data' => 'init:ExampleController@boot:5:0', '--enque' => true]);

        $data = include $this->dir . '/config/actions.php';
        $this->assertCount(1, $data);
        $this->assertSame('init', $data[0][0]);
        $this->assertSame('Acme\\Controllers\\ExampleController', $data[0][1][0]);
        $this->assertSame('boot', $data[0][1][1]);
        $this->assertSame(5, $data[0][2]);
    }

    public function testMakeCptWritesModularConfig(): void
    {
        $tester = new CommandTester($this->app->find('make:cpt'));
        $tester->execute(['name' => 'Books']);

        $data = include $this->dir . '/config/cpt.php';
        $this->assertCount(1, $data);
        $this->assertSame('Books', $data[0]['singular']);
        $this->assertSame('books', $data[0]['slug']);
        $this->assertTrue($data[0]['gutenberg']); // v2 key, no 'gutemberg'
    }

    public function testMakeShortcodeEnqueue(): void
    {
        file_put_contents(
            $this->dir . '/src/Controllers/ExampleController.php',
            "<?php\nnamespace Acme\\Controllers;\nclass ExampleController {}\n"
        );
        $tester = new CommandTester($this->app->find('make:shortcode'));
        $tester->execute(['data' => 'hola:ExampleController@saluda', '--enque' => true]);

        $data = include $this->dir . '/config/shortcodes.php';
        $this->assertCount(1, $data);
        $this->assertSame('hola', $data[0][0]);
    }

    public function testMakeServiceModelTest(): void
    {
        $tester = new CommandTester($this->app->find('make:service'));
        $tester->execute(['name' => 'Payments']);
        $this->assertFileExists($this->dir . '/src/Services/PaymentsService.php');
        $this->assertStringContainsString('namespace Acme\\Services;', file_get_contents($this->dir . '/src/Services/PaymentsService.php'));

        $tester = new CommandTester($this->app->find('make:model'));
        $tester->execute(['name' => 'Book']);
        $this->assertFileExists($this->dir . '/src/Models/Book.php');
        $this->assertStringContainsString("'book'", file_get_contents($this->dir . '/src/Models/Book.php'));

        $tester = new CommandTester($this->app->find('make:test'));
        $tester->execute(['name' => 'Book']);
        $this->assertFileExists($this->dir . '/tests/BookTest.php');
    }

    public function testMakeTaxonomyWritesModularConfig(): void
    {
        $tester = new CommandTester($this->app->find('make:taxonomy'));
        $tester->execute(['name' => 'Genre', '--post-type' => 'book']);

        $data = include $this->dir . '/config/taxonomies.php';
        $this->assertCount(1, $data);
        $this->assertSame('Genre', $data[0]['singular']);
        $this->assertSame('genre', $data[0]['slug']);
        $this->assertSame('book', $data[0]['post_type']);
        $this->assertSame('Genres', $data[0]['plural']);
    }

    public function testMakeTaxonomyDedupesExisting(): void
    {
        $tester = new CommandTester($this->app->find('make:taxonomy'));
        $tester->execute(['name' => 'Genre', '--post-type' => 'book']);
        $tester->execute(['name' => 'genre', '--post-type' => 'post']);

        $data = include $this->dir . '/config/taxonomies.php';
        $this->assertCount(1, $data);
    }

    public function testMakeOptionWritesModularConfig(): void
    {
        $tester = new CommandTester($this->app->find('make:option'));
        $tester->execute(['key' => 'default_status', 'value' => 'publish']);

        $data = include $this->dir . '/config/options.php';
        $this->assertArrayHasKey('default_status', $data);
        $this->assertSame('publish', $data['default_status']);
    }

    public function testMakeOptionEscapesQuotesAndDedupes(): void
    {
        $tester = new CommandTester($this->app->find('make:option'));
        $tester->execute(['key' => 'greeting', 'value' => "it's a test"]);
        $tester->execute(['key' => 'greeting', 'value' => 'other']);

        $data = include $this->dir . '/config/options.php';
        $this->assertSame("it's a test", $data['greeting']);
        $this->assertCount(1, $data);
    }

    public function testMakeBlockWritesBlockJsonAndEnqueues(): void
    {
        $tester = new CommandTester($this->app->find('make:block'));
        $tester->execute(['name' => 'acme/hero', '--dynamic' => true, '--enque' => true]);

        $json = json_decode(file_get_contents($this->dir . '/assets/blocks/hero/block.json'), true);
        $this->assertSame('acme/hero', $json['name']);
        $this->assertSame('file:./render.php', $json['render']);
        $this->assertFileExists($this->dir . '/assets/blocks/hero/render.php');

        $data = include $this->dir . '/config/blocks.php';
        $this->assertSame('assets/blocks/hero', $data[0]['path']);
    }

    public function testConfigListOutputsRegisteredEntries(): void
    {
        file_put_contents(
            $this->dir . '/config/actions.php',
            "<?php\nreturn [\n    ['init', ['Acme\\\\X', 'boot'], 5, 1],\n];\n"
        );
        $tester = new CommandTester($this->app->find('config:list'));
        $tester->execute(['--type' => 'actions']);
        $display = $tester->getDisplay();
        $this->assertStringContainsString('init', $display);
        $this->assertStringContainsString('prio 5', $display);
    }

    public function testStubPublishCopiesStubs(): void
    {
        $tester = new CommandTester($this->app->find('stub:publish'));
        $tester->execute([]);
        $this->assertFileExists($this->dir . '/dev/stubs/command.stub');
        $this->assertFileExists($this->dir . '/dev/stubs/model.stub');
    }
}
