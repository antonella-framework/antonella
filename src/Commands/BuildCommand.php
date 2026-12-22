<?php

namespace Antonella\Commands;

use Antonella\Application;
use Antonella\Audit\Finding;
use Antonella\Audit\GuardFixer;
use Antonella\Audit\StaticAuditor;
use Antonella\Build\IgnoreParser;
use Antonella\Build\OrphanAnalyzer;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ConfirmationQuestion;

/**
 * build (alias v1: makeup)
 *
 * Isolated production build:
 *   1. static orphan-code scan of src/ and config/ (dev packages, debug calls)
 *   2. conditional Vite build (only when package.json exists)
 *   3. filtered copy of the project into a temp dir driven by .antonellaignore
 *   4. composer install --no-dev --optimize-autoloader inside the temp copy
 *   5. zip of the temp copy
 *
 * Safety net: dev tooling can never reach the zip even if .antonellaignore
 * re-includes it (FORCE_EXCLUDE below).
 */
class BuildCommand extends BaseCommand
{
    protected static $defaultName = 'build';

    /** Paths that can NEVER ship, regardless of .antonellaignore negations. */
    private const FORCE_EXCLUDE = [
        'vendor/antonella-framework/antonella/',
        'src/Commands/',
        'tests/',
        '.antonellaignore',
    ];

    /** Rules used when the project has no .antonellaignore yet. */
    private const DEFAULT_IGNORE = <<<'TXT'
        # --- Antonella default build exclusions ---
        .git/
        .github/
        .phpunit.cache/
        dev/
        docs/
        node_modules/
        cypress/
        wp-test/
        tests/
        src/Commands/

        .gitignore
        .gitattributes
        .gitmodules
        .antonellaignore
        .env
        .env.*
        .phpcs.xml

        antonella
        composer.json
        composer.lock
        package.json
        package-lock.json
        phpunit.xml
        phpunit.xml.dist
        webpack.mix.js
        webpack.config.js
        mix-manifest.json
        docker-compose.yaml
        docker-compose.yml
        bitbucket-pipelines.yml
        wp-cli.phar

        vendor/bin/
        vendor/antonella-framework/antonella/

        *.zip
        *.log
        TXT;

    private string $dir = '';

    protected function configure()
    {
        $this->setDescription('Build a production .zip of the plugin (isolated temp dir, --no-dev autoloader)')
            ->addOption('strict', null, InputOption::VALUE_NONE, 'Fail the build when dev-code findings exist')
            ->addOption('audit', null, InputOption::VALUE_NONE, 'Run the doctor/audit command before packaging (if available)')
            ->addOption('plugin-check', null, InputOption::VALUE_NONE, 'With --audit: also run wp plugin check inside the docker wpcli service')
            ->addOption('no-zip', null, InputOption::VALUE_NONE, 'Leave the filtered copy in a temp dir without zipping');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->dir = $this->getDirBase();
        $name = basename($this->dir);

        $output->writeln('<info>📦 Antonella build — packing plugin</info>');

        // --- 0. mandatory ABSPATH guard gate ---
        // Any executable PHP file missing the guard can be invoked directly
        // over the web, bypassing WordPress entirely. Never ship that.
        if (!$this->abspathGate($input, $output)) {
            return self::FAILURE;
        }

        // --- 0. optional audit ---
        if ($input->getOption('audit')) {
            if ($this->getApplication()->has('doctor')) {
                $output->writeln('<comment>🔍 Running doctor before build…</comment>');
                // doctor needs its own input — the build ArgvInput would fail
                // to bind against doctor's definition. --strict propagates so
                // findings actually gate the build.
                $doctorInput = new ArrayInput([
                    'command' => 'doctor',
                    '--strict' => true,
                    '--plugin-check' => (bool) $input->getOption('plugin-check'),
                ]);
                $audit = $this->getApplication()->find('doctor')->run($doctorInput, $output);
                if ($audit !== self::SUCCESS) {
                    $output->writeln('<error>❌ Audit failed — aborting build</error>');
                    return self::FAILURE;
                }
            } else {
                $output->writeln('<comment>⚠️  --audit given but no doctor/audit command is registered; skipping</comment>');
            }
        }

        // --- 1. static orphan-code scan ---
        $analyzer = new OrphanAnalyzer();
        $findings = $analyzer->analyzeDirs([
            $this->dir . '/src',
            $this->dir . '/config',
        ]);
        if ($findings !== []) {
            $output->writeln(sprintf('<comment>⚠️  %d dev-code finding(s) in src//config:</comment>', count($findings)));
            foreach (array_slice($findings, 0, 20) as $f) {
                $output->writeln(sprintf('   <comment>%s:%d</comment> %s', str_replace($this->dir . '/', '', $f['file']), $f['line'], $f['message']));
            }
            if (count($findings) > 20) {
                $output->writeln(sprintf('   … and %d more', count($findings) - 20));
            }
            if ($input->getOption('strict')) {
                $output->writeln('<error>❌ --strict: build aborted due to dev-code findings</error>');
                return self::FAILURE;
            }
        } else {
            $output->writeln('<info>✅ No dev-code findings in src/ + config/</info>');
        }

        // --- 2. conditional Vite build ---
        if (is_file($this->dir . '/package.json')) {
            $output->writeln('<comment>⚡ package.json found — running frontend build</comment>');
            exec('cd ' . escapeshellarg($this->dir) . ' && npm run build 2>&1', $viteOut, $viteCode);
            if ($viteCode !== 0) {
                $output->writeln('<error>❌ Frontend build failed:</error>');
                $output->writeln(implode("\n", array_slice($viteOut, -15)));
                return self::FAILURE;
            }
            $output->writeln('<info>✅ Frontend build done</info>');
        }

        // --- 3. filtered copy to temp dir ---
        $ignore = $this->buildIgnore();
        $tmp = sys_get_temp_dir() . '/antonella-build-' . $name . '-' . uniqid();
        mkdir($tmp, 0755, true);
        $copied = $this->copyFiltered($this->dir, $tmp, $ignore);
        $output->writeln(sprintf('<info>📁 %d files copied to isolated build dir</info>', $copied));

        // --- 4. production autoloader ---
        // composer.json/lock are always copied into the temp dir (needed for
        // install) and removed afterwards if .antonellaignore excludes them.
        if (is_file($this->dir . '/composer.json')) {
            copy($this->dir . '/composer.json', $tmp . '/composer.json');
            if (is_file($this->dir . '/composer.lock')) {
                copy($this->dir . '/composer.lock', $tmp . '/composer.lock');
            }
            $output->writeln('<comment>🎼 composer install --no-dev --optimize-autoloader</comment>');
            exec(sprintf('cd %s && composer install --no-dev --optimize-autoloader --quiet 2>&1', escapeshellarg($tmp)), $composerOut, $composerCode);
            if ($composerCode !== 0) {
                $output->writeln('<error>❌ composer install --no-dev failed:</error>');
                $output->writeln(implode("\n", array_slice($composerOut, -15)));
                return self::FAILURE;
            }
            if ($ignore->ignores('composer.json') || $ignore->ignores('composer.lock')) {
                @unlink($tmp . '/composer.json');
                @unlink($tmp . '/composer.lock');
            }
        }

        // --- 5. zip ---
        if ($input->getOption('no-zip')) {
            $output->writeln('<info>✅ Build copy left at: ' . $tmp . '</info>');
            return self::SUCCESS;
        }

        $zipName = $this->dir . '/' . $name . '.zip';
        if (is_file($zipName)) {
            unlink($zipName);
        }
        $this->zipDir($tmp, $zipName, $name);
        $this->removeDir($tmp);

        $output->writeln('<info>============================</info>');
        $output->writeln('<info>✅ The plugin\'s zip file is OK: ' . $name . '.zip</info>');
        $output->writeln('<info>============================</info>');

        return self::SUCCESS;
    }

    /**
     * Mandatory pre-build gate: no executable PHP file may ship without an
     * ABSPATH guard. Interactive runs offer to auto-fix; non-interactive
     * runs (CI) fail with the full report and remediation instructions.
     */
    private function abspathGate(InputInterface $input, OutputInterface $output): bool
    {
        $violations = $this->abspathViolations();
        if ($violations === []) {
            return true;
        }

        $output->writeln(sprintf(
            '<error>🚨 %d PHP file(s) missing the ABSPATH guard — executable directly from the web:</error>',
            count($violations)
        ));
        foreach ($violations as $file) {
            $output->writeln("   <comment>• $file</comment>");
        }
        $output->writeln('<comment>   Why: without `defined(\'ABSPATH\') or exit;` anyone can invoke these files');
        $output->writeln('   by URL with no WordPress loaded — no login, no nonces, no capability checks.</comment>');

        if ($input->isInteractive()) {
            $question = new ConfirmationQuestion(
                '<question>Insert the guard automatically in all of them? [Y/n] </question>',
                true
            );
            if ($this->getHelper('question')->ask($input, $output, $question)) {
                $targets = array_map(fn ($f) => $this->dir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $f), $violations);
                $fixed = (new GuardFixer())->fixAll($targets);
                $output->writeln(sprintf('<info>🔧 Guard inserted in %d file(s).</info>', count($fixed)));
                $remaining = $this->abspathViolations();
                if ($remaining === []) {
                    $output->writeln('<info>✅ ABSPATH gate passes — continuing build.</info>');
                    return true;
                }
                $output->writeln('<error>❌ Still unguarded: ' . implode(', ', $remaining) . ' — fix manually.</error>');
                return false;
            }
            $output->writeln('<error>❌ Build aborted — run `php antonella doctor --fix` or add the guards manually.</error>');
            return false;
        }

        $output->writeln('<error>❌ Build aborted (non-interactive). Fix with `php antonella doctor --fix` and rebuild.</error>');
        return false;
    }

    /**
     * @return string[] project-relative paths of executable files missing the guard
     */
    private function abspathViolations(): array
    {
        // Only files that would actually ship matter: runtime artifacts like
        // compiled Blade cache (storage/cache/*.php) live in the dev tree but
        // are excluded by .antonellaignore, so they are not the gate's business.
        $ignore = $this->buildIgnore();
        $files = [];
        foreach ((new StaticAuditor())->audit($this->dir) as $f) {
            if ($f->code === 'ABSPATH_GUARD' && $f->severity === Finding::ERROR) {
                $rel = str_replace('\\', '/', (string) $f->file);
                if ($this->forcedExclude($rel) || $ignore->ignores($rel, false)) {
                    continue;
                }
                $files[] = $f->file;
            }
        }
        return array_values(array_unique($files));
    }

    private function buildIgnore(): IgnoreParser
    {
        $ignore = IgnoreParser::fromFile($this->dir . '/.antonellaignore');
        if (!is_file($this->dir . '/.antonellaignore')) {
            $ignore = IgnoreParser::fromString(self::DEFAULT_IGNORE);
        }
        return $ignore;
    }

    /**
     * Recursively copy $src into $dst skipping ignored + forced-excluded paths.
     */
    private function copyFiltered(string $src, string $dst, IgnoreParser $ignore): int
    {
        $copied = 0;
        $srcLen = strlen($src) + 1;

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($src, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $file) {
            $rel = str_replace('\\', '/', substr($file->getPathname(), $srcLen));
            if ($this->forcedExclude($rel) || $ignore->ignores($rel, $file->isDir())) {
                continue;
            }
            $target = $dst . '/' . $rel;
            if ($file->isDir()) {
                if (!is_dir($target)) {
                    mkdir($target, 0755, true);
                }
            } else {
                if (!is_dir(dirname($target))) {
                    mkdir(dirname($target), 0755, true);
                }
                copy($file->getPathname(), $target);
                $copied++;
            }
        }

        return $copied;
    }

    private function forcedExclude(string $rel): bool
    {
        foreach (self::FORCE_EXCLUDE as $rule) {
            if (str_ends_with($rule, '/')) {
                if ($rel === rtrim($rule, '/') || str_starts_with($rel, $rule)) {
                    return true;
                }
            } elseif ($rel === $rule) {
                return true;
            }
        }
        return false;
    }

    /**
     * Zip the build copy. Entries are prefixed with a top-level folder named
     * after the plugin slug — without it, WordPress installs the upload into
     * a random `name-<hash>/` directory instead of `<slug>/` (issue #34).
     */
    private function zipDir(string $src, string $zipPath, string $folder): void
    {
        $zip = new \ZipArchive();
        $zip->open($zipPath, \ZipArchive::CREATE);
        $zip->addEmptyDir($folder);
        $srcLen = strlen($src) + 1;

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($src, \RecursiveDirectoryIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                // Forward slashes inside the zip regardless of host OS.
                $local = str_replace('\\', '/', substr($file->getPathname(), $srcLen));
                $zip->addFile($file->getPathname(), $folder . '/' . $local);
            }
        }
        $zip->close();
    }

    private function removeDir(string $dir): void
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($dir);
    }
}
