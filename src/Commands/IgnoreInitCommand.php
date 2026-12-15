<?php

namespace Antonella\Commands;

use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * ignore:init — create the project's .antonellaignore file.
 */
class IgnoreInitCommand extends BaseCommand
{
    protected static $defaultName = 'ignore:init';

    protected function configure()
    {
        $this->setDescription('Create a default .antonellaignore (gitignore syntax) in the project root');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $target = $this->getDirBase() . '/.antonellaignore';

        if (is_file($target)) {
            $output->writeln('<comment>⚠️  .antonellaignore already exists — not overwritten</comment>');
            return self::FAILURE;
        }

        file_put_contents($target, <<<'TXT'
            # .antonellaignore — files excluded from the production .zip
            # Same syntax as .gitignore: * ? ** wildcards, dir/, !re-include

            # VCS / CI
            .git/
            .github/
            .gitignore
            .gitattributes

            # Dev tooling
            dev/
            node_modules/
            tests/
            src/Commands/
            .phpunit.cache/
            phpunit.xml
            phpunit.xml.dist

            # Package managers (composer install --no-dev regenerates vendor/)
            composer.json
            composer.lock
            package.json
            package-lock.json
            webpack.mix.js
            webpack.config.js

            # Antonella CLI
            antonella
            vendor/bin/
            vendor/antonella-framework/antonella/

            # Env / secrets — NEVER ship
            .env
            .env.*

            # Docker dev environment
            docker-compose.yaml
            docker-compose.yml
            docker/

            # Docs / misc
            docs/
            *.zip
            *.log
            TXT);

        $output->writeln('<info>✅ .antonellaignore created</info>');
        $output->writeln('<comment>Edit it to tune what the build excludes (gitignore syntax).</comment>');

        return self::SUCCESS;
    }
}
