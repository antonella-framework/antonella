<?php

namespace Antonella\Commands;

use Antonella\Classes\NamespaceRewriter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ConfirmationQuestion;

/**
 * update:runtime — sync the canonical framework runtime into this plugin.
 *
 * The runtime (Hooks, Install, Security, …) ships embedded in every plugin
 * rather than as a composer package — that is what keeps several Antonella
 * plugins isolated inside one WordPress. The price is that fixes landing in
 * the framework repo do not reach already-generated plugins by themselves.
 * This command copies the canonical runtime files over the local ones,
 * rewriting the namespace to the plugin's own with the token-based
 * NamespaceRewriter. Userland code (Controllers, custom Models/Services,
 * Commands, config/) is never touched — only the fixed runtime list.
 *
 * Source resolution order:
 *   --source=/local/clone   use a local checkout of the framework repo
 *   (default)               download the GitHub tarball of --ref
 */
class UpdateRuntimeCommand extends BaseCommand
{
    protected static $defaultName = 'update:runtime';

    private const DEFAULT_REPO = 'cehojac/antonella-framework-for-wp';
    private const DEFAULT_REF  = '2.0.x';

    /**
     * The canonical runtime files, relative to the framework repo root.
     * Example/userland classes (Controllers/ExampleController,
     * Services/ExampleService, …) are deliberately excluded.
     */
    private const RUNTIME_FILES = [
        'src/Api.php',
        'src/CallbackResolver.php',
        'src/Config.php',
        'src/ConfigRepository.php',
        'src/Desactivate.php',
        'src/Gutenberg.php',
        'src/Hooks.php',
        'src/Init.php',
        'src/Install.php',
        'src/Language.php',
        'src/MenuIcon.php',
        'src/PostTypes.php',
        'src/Request.php',
        'src/Security.php',
        'src/Shortcodes.php',
        'src/Start.php',
        'src/Uninstall.php',
        'src/Users.php',
        'src/Widgets.php',
        'src/Admin/Admin.php',
        'src/Admin/Dashboard.php',
        'src/Models/Model.php',
        'src/Services/Service.php',
        'src/helpers.php',
    ];

    protected function configure()
    {
        $this->setDescription('Update the embedded framework runtime (src/) from the canonical framework repo, preserving the plugin namespace')
            ->addOption('source', 's', InputOption::VALUE_REQUIRED, 'Local path of a framework repo clone instead of downloading from GitHub')
            ->addOption('ref', 'r', InputOption::VALUE_REQUIRED, 'Git ref (branch/tag) to download when no local source is given', self::DEFAULT_REF)
            ->addOption('yes', 'y', InputOption::VALUE_NONE, 'Do not ask for confirmation')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'List what would change without writing anything');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln('<info>🔄 Antonella runtime updater</info>');

        $projectDir = $this->getDirBase();
        if (!is_file($projectDir . '/composer.json')) {
            $output->writeln('<error>❌ No composer.json here — run inside a plugin project</error>');
            return self::FAILURE;
        }

        try {
            $namespace = $this->getNamespace();
        } catch (\Throwable $e) {
            $output->writeln('<error>❌ Cannot read the plugin namespace from composer.json: ' . $e->getMessage() . '</error>');
            return self::FAILURE;
        }

        $source = $input->getOption('source');
        $cleanup = null;
        if ($source) {
            $sourceDir = realpath($source);
            if (!$sourceDir || !is_dir($sourceDir . '/src')) {
                $output->writeln('<error>❌ --source does not look like a framework repo (no src/): ' . $source . '</error>');
                return self::FAILURE;
            }
        } else {
            $ref = (string) $input->getOption('ref');
            $output->writeln("<comment>📥 Downloading runtime {$ref} from " . self::DEFAULT_REPO . '…</comment>');
            try {
                [$sourceDir, $cleanup] = $this->downloadRepo($ref);
            } catch (\Throwable $e) {
                $output->writeln('<error>❌ Download failed: ' . $e->getMessage() . '</error>');
                $output->writeln('<info>💡 You can clone the framework repo and pass --source=/path/to/clone</info>');
                return self::FAILURE;
            }
        }

        try {
            $plan = $this->buildPlan($sourceDir, $projectDir, $namespace, $output);
        } finally {
            if ($cleanup) {
                $cleanup();
            }
        }

        if ($plan['missing_source']) {
            $output->writeln('<comment>⚠️  Not present in the source runtime (skipped):</comment>');
            foreach ($plan['missing_source'] as $rel) {
                $output->writeln('   - ' . $rel);
            }
        }

        if (!$plan['write'] && !$plan['create']) {
            $output->writeln('<success>✅ Runtime already up to date — nothing to do</success>');
            return self::SUCCESS;
        }

        foreach ($plan['create'] as $rel) {
            $output->writeln("<info>  + new:</info> {$rel}");
        }
        foreach ($plan['write'] as $rel) {
            $output->writeln("<comment>  ~ update:</comment> {$rel}");
        }
        $output->writeln('<comment>  = unchanged: ' . count($plan['same']) . ' file(s)</comment>');

        if ($input->getOption('dry-run')) {
            $output->writeln('<comment>🚧 dry-run — nothing written</comment>');
            return self::SUCCESS;
        }

        if (!$input->getOption('yes')) {
            $helper = $this->getHelper('question');
            $question = new ConfirmationQuestion('Apply these changes? [y/N] ', false);
            if (!$helper->ask($input, $output, $question)) {
                $output->writeln('<comment>Aborted — nothing written</comment>');
                return self::SUCCESS;
            }
        }

        foreach (array_merge($plan['create'], $plan['write']) as $rel) {
            $target = $projectDir . '/' . $rel;
            @mkdir(dirname($target), 0777, true);
            file_put_contents($target, $plan['contents'][$rel]);
        }

        $output->writeln(sprintf(
            '<success>✅ Runtime synced: %d updated, %d added, %d unchanged</success>',
            count($plan['write']),
            count($plan['create']),
            count($plan['same'])
        ));
        $output->writeln('<info>💡 Review the diff with git and run your tests (php antonella test)</info>');

        return self::SUCCESS;
    }

    /**
     * Compare every canonical runtime file with its local counterpart and
     * bucket them into create/write/same, with the rewritten contents ready.
     *
     * @return array{write: string[], create: string[], same: string[], missing_source: string[], contents: array<string, string>}
     */
    private function buildPlan(string $sourceDir, string $projectDir, string $namespace, OutputInterface $output): array
    {
        $plan = ['write' => [], 'create' => [], 'same' => [], 'missing_source' => [], 'contents' => []];

        foreach (self::RUNTIME_FILES as $rel) {
            $srcFile = $sourceDir . '/' . $rel;
            if (!is_file($srcFile)) {
                $plan['missing_source'][] = $rel;
                continue;
            }

            $code = (string) file_get_contents($srcFile);
            $rewritten = NamespaceRewriter::rewriteCode($code, 'CH', $namespace);

            $target = $projectDir . '/' . $rel;
            if (!is_file($target)) {
                $plan['create'][] = $rel;
                $plan['contents'][$rel] = $rewritten;
                continue;
            }

            if ((string) file_get_contents($target) === $rewritten) {
                $plan['same'][] = $rel;
                continue;
            }

            $plan['write'][] = $rel;
            $plan['contents'][$rel] = $rewritten;
        }

        return $plan;
    }

    /**
     * Download the framework repo tarball and extract it to a temp dir.
     * Uses PharData (native tar.gz support) so no ext-zip is required.
     *
     * @return array{0: string, 1: callable} extracted dir and cleanup fn
     */
    private function downloadRepo(string $ref): array
    {
        // Refs are ambiguous — 2.0.x is a branch, v2.0.0 would be a tag.
        // Try the branch first and fall back to the tag.
        $urls = [
            sprintf('https://codeload.github.com/%s/tar.gz/refs/heads/%s', self::DEFAULT_REPO, $ref),
            sprintf('https://codeload.github.com/%s/tar.gz/refs/tags/%s', self::DEFAULT_REPO, $ref),
        ];

        $tmp = sys_get_temp_dir() . '/antonella-runtime-' . uniqid();
        @mkdir($tmp, 0777, true);
        $tarball = $tmp . '/repo.tar.gz';

        $ctx = stream_context_create(['http' => ['follow_location' => 1, 'timeout' => 30], 'https' => ['follow_location' => 1, 'timeout' => 30]]);
        $downloaded = false;
        foreach ($urls as $url) {
            if (@copy($url, $tarball, $ctx) && filesize($tarball) > 0) {
                $downloaded = true;
                break;
            }
        }
        if (!$downloaded) {
            throw new \RuntimeException('could not download ref "' . $ref . '" as branch or tag');
        }

        $phar = new \PharData($tarball);
        $phar->extractTo($tmp . '/x', null, true);

        // codeload extracts into a single <repo>-<ref>/ top folder
        $dirs = glob($tmp . '/x/*', GLOB_ONLYDIR) ?: [];
        if (count($dirs) !== 1) {
            throw new \RuntimeException('unexpected tarball layout');
        }

        $cleanup = function () use ($tmp) {
            $it = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($tmp, \RecursiveDirectoryIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::CHILD_FIRST
            );
            foreach ($it as $f) {
                $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
            }
            @rmdir($tmp);
        };

        return [$dirs[0], $cleanup];
    }
}
