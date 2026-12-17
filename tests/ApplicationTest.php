<?php

namespace Antonella\Tests;

use Antonella\Application;
use PHPUnit\Framework\TestCase;

final class ApplicationTest extends TestCase
{
    public function testRegistersPackageCommands(): void
    {
        $app = new Application(sys_get_temp_dir());

        foreach (['make:controller', 'make:cpt', 'make:widget', 'make:shortcode',
                  'make:block', 'make:command', 'add:action', 'add:filter',
                  'add', 'remove', 'makeup', 'namespace', 'refresh', 'serve',
                  'batch', 'setname', 'test'] as $name) {
            $this->assertTrue($app->has($name), "command '$name' not registered");
        }
    }

    public function testV1AliasesResolve(): void
    {
        $app = new Application(sys_get_temp_dir());

        $this->assertSame('refresh', $app->find('updateproject')->getName());
        $this->assertSame('make:controller', $app->find('make')->getName());
        $this->assertSame('make:cpt', $app->find('cpt')->getName());
        $this->assertSame('make:widget', $app->find('widget')->getName());
        $this->assertSame('make:block', $app->find('block')->getName());
        $this->assertSame('make:helper', $app->find('helper')->getName());
    }

    public function testProjectDirIsExposed(): void
    {
        $dir = sys_get_temp_dir();
        new Application($dir);
        $this->assertSame(rtrim($dir, '/\\'), Application::projectDir());
    }

    public function testDiscoversUserCommands(): void
    {
        $dir = sys_get_temp_dir() . '/ant-proj-' . uniqid();
        mkdir($dir . '/src/Commands', 0777, true);
        file_put_contents(
            $dir . '/composer.json',
            json_encode(['autoload' => ['psr-4' => ['Acme\\' => 'src/']]])
        );
        file_put_contents($dir . '/src/Commands/MyTaskCommand.php', <<<'PHP'
            <?php
            namespace Acme\Commands;

            use Symfony\Component\Console\Command\Command;

            class MyTaskCommand extends Command
            {
                protected function configure(): void
                {
                    $this->setName('acme:task');
                }
            }
            PHP);

        $app = new Application($dir);

        $this->assertTrue($app->has('acme:task'));
        $this->assertInstanceOf(\Acme\Commands\MyTaskCommand::class, $app->find('acme:task'));
    }

    public function testMakeCommandGeneratesDiscoverableUserCommand(): void
    {
        $dir = sys_get_temp_dir() . '/ant-proj-' . uniqid();
        mkdir($dir . '/src/Commands', 0777, true);
        file_put_contents(
            $dir . '/composer.json',
            json_encode(['autoload' => ['psr-4' => ['Acme\\' => 'src/']]])
        );

        $app = new Application($dir);
        $tester = new \Symfony\Component\Console\Tester\CommandTester($app->find('make:command'));
        $status = $tester->execute(['name' => 'Deploy', 'short-code' => 'acme:deploy']);

        $this->assertSame(0, $status);
        $file = $dir . '/src/Commands/DeployCommand.php';
        $this->assertFileExists($file);
        $code = file_get_contents($file);
        $this->assertStringContainsString('namespace Acme\\Commands;', $code);
        $this->assertStringContainsString("'acme:deploy'", $code);
        $this->assertStringContainsString('use Antonella\\Commands\\BaseCommand;', $code);

        // A fresh Application boots the generated command automatically.
        $app2 = new Application($dir);
        $this->assertTrue($app2->has('acme:deploy'));
    }
}
