<?php

namespace Antonella\Commands;

use Antonella\Audit\Finding;
use Antonella\Audit\GuardFixer;
use Antonella\Audit\PluginCheckRunner;
use Antonella\Audit\StaticAuditor;
use Antonella\Build\OrphanAnalyzer;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

use function Termwind\render;

/**
 * `antonella doctor` (alias `audit`) — hybrid audit:
 *  - static offline pass (ABSPATH guards, sanitization, nonces, $wpdb->prepare,
 *    encapsulation, orphan dev code)
 *  - WP-CLI Plugin Check inside the project's docker-compose wpcli service
 */
class DoctorCommand extends BaseCommand
{
    protected static $defaultName = 'doctor';

    protected function configure()
    {
        $this->setDescription('Audit the plugin: static security/OOP checks + WP-CLI Plugin Check (Docker)')
             ->setHelp('php antonella doctor [--plugin-check] [--slug=name] [--strict]')
             ->addOption('plugin-check', 'p', InputOption::VALUE_NONE, 'Also run wp plugin check inside docker (wpcli service)')
             ->addOption('slug', null, InputOption::VALUE_REQUIRED, 'Plugin slug for plugin-check (default: main file basename)')
             ->addOption('strict', 's', InputOption::VALUE_NONE, 'Exit non-zero on any ERROR (for CI / build --audit)')
             ->addOption('fix', 'f', InputOption::VALUE_NONE, 'Auto-fix missing ABSPATH guards, then re-scan');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $dir = $this->getDirBase();
        $output->writeln('<info>🩺 Antonella Doctor</info>');

        // Static pass
        $findings = (new StaticAuditor())->audit($dir);

        // --fix: auto-remediate missing ABSPATH guards, then re-scan so the
        // report reflects the fixed state.
        if ($input->getOption('fix')) {
            $targets = [];
            foreach ($findings as $f) {
                if ($f->code === 'ABSPATH_GUARD' && $f->severity === Finding::ERROR) {
                    $targets[] = $dir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $f->file);
                }
            }
            $fixed = (new GuardFixer())->fixAll(array_unique($targets));
            if ($fixed !== []) {
                $output->writeln(sprintf('<info>🔧 ABSPATH guard inserted in %d file(s):</info>', count($fixed)));
                foreach ($fixed as $path) {
                    $output->writeln('   ✅ ' . str_replace($dir . DIRECTORY_SEPARATOR, '', $path));
                }
                $findings = (new StaticAuditor())->audit($dir);
            } elseif ($targets !== []) {
                $output->writeln('<comment>⚠️  Could not auto-fix some guards — review manually (mixed HTML/PHP?).</comment>');
            } else {
                $output->writeln('<info>✅ No missing ABSPATH guards to fix.</info>');
            }
        }

        // Orphan pass — dev-namespace references in production code
        // (Issue #5: doctor's static mode must detect them, not just build).
        foreach ((new OrphanAnalyzer())->analyzeDirs([$dir . '/src', $dir . '/config']) as $f) {
            $findings[] = new Finding(
                Finding::WARNING,
                $f['file'],
                $f['line'],
                'ORPHAN_DEV_DEP',
                $f['message']
            );
        }
        $output->writeln(sprintf('<comment>Static scan:</comment> %d finding(s)', count($findings)));

        // Plugin Check pass (opt-in — needs a running docker env)
        if ($input->getOption('plugin-check')) {
            $slug = $input->getOption('slug') ?? $this->guessSlug($dir);
            $output->writeln(sprintf('<comment>Plugin Check:</comment> docker wpcli → %s', $slug));
            $res = (new PluginCheckRunner())->run($dir, $slug);
            if ($res['error']) {
                $output->writeln('<error>⚠️  ' . $res['error'] . '</error>');
            }
            $findings = array_merge($findings, $res['findings']);
        } else {
            $output->writeln('<comment>Plugin Check skipped (use --plugin-check with docker running).</comment>');
        }

        $this->renderReport($findings);

        $errors = count(array_filter($findings, fn ($f) => $f->severity === Finding::ERROR));
        if ($errors > 0 && $input->getOption('strict')) {
            return self::FAILURE;
        }
        return self::SUCCESS;
    }

    /**
     * @param Finding[] $findings
     */
    private function renderReport(array $findings): void
    {
        $counts = [Finding::ERROR => 0, Finding::WARNING => 0, Finding::INFO => 0];
        $rows = '';
        foreach ($findings as $f) {
            $counts[$f->severity]++;
            $color = match ($f->severity) {
                Finding::ERROR   => 'text-red-400',
                Finding::WARNING => 'text-yellow-300',
                default          => 'text-gray-400',
            };
            $rows .= sprintf(
                '<div><span class="%s font-bold">[%s]</span> <span class="text-cyan-300">%s:%d</span> %s <span class="text-gray-500">(%s)</span></div>',
                $color, $f->severity, htmlspecialchars($f->file), $f->line,
                htmlspecialchars($f->message), htmlspecialchars($f->code)
            );
        }

        render(sprintf(
            '<div class="mx-2 my-1 px-1">
                <div class="font-bold">🩺 Antonella Doctor — audit report</div>
                <div class="mt-1"><span class="text-red-400">%d error(s)</span>, <span class="text-yellow-300">%d warning(s)</span>, <span class="text-gray-400">%d info</span></div>
                %s
            </div>',
            $counts[Finding::ERROR], $counts[Finding::WARNING], $counts[Finding::INFO],
            $rows === '' ? '<div class="text-green-400 mt-1">✅ No findings.</div>' : '<div class="mt-1">' . $rows . '</div>'
        ));
    }

    private function guessSlug(string $dir): string
    {
        // Prefer the plugin header file slug; fall back to composer package name.
        foreach (glob($dir . '/*.php') ?: [] as $f) {
            if (str_contains(file_get_contents($f), 'Plugin Name:')) {
                return basename($f, '.php');
            }
        }
        $composer = json_decode((string) @file_get_contents($dir . '/composer.json'), true);
        return basename((string) ($composer['name'] ?? basename($dir)));
    }
}
