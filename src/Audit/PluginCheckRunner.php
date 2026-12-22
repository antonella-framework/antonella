<?php

namespace Antonella\Audit;

/**
 * Runs WP-CLI Plugin Check inside the plugin's docker-compose environment and
 * normalizes the JSON report into Findings.
 *
 * Requires the template's docker-compose to expose a `wpcli` service with the
 * `wp plugin check` command available (preinstalled in the v2 image).
 */
final class PluginCheckRunner
{
    /**
     * @return array{findings: Finding[], raw: ?string, error: ?string}
     */
    public function run(string $projectDir, string $slug): array
    {
        if (!file_exists($projectDir . '/docker-compose.yaml') && !file_exists($projectDir . '/docker-compose.yml')) {
            return ['findings' => [], 'raw' => null, 'error' => 'docker-compose.yaml not found in the project — start the dev environment first (antonella serve).'];
        }

        $cmd = sprintf(
            'docker compose exec -T wpcli wp plugin check %s --format=json --allow-root 2>&1',
            escapeshellarg($slug)
        );

        $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $process = proc_open($cmd, $descriptors, $pipes, $projectDir);
        if (!is_resource($process)) {
            return ['findings' => [], 'raw' => null, 'error' => 'Could not start docker compose process.'];
        }
        fclose($pipes[0]);
        $out = stream_get_contents($pipes[1]);
        $err = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exit = proc_close($process);

        $raw = trim(($out ?? '') . "\n" . ($err ?? ''));

        // plugin-check 2.x emits one "FILE: <path>" + JSON-array block per
        // file — not a single JSON document. Older versions emitted a single
        // object; both shapes are handled.
        if (strpos($raw, 'FILE: ') !== false) {
            return ['findings' => $this->parseFileBlocks($raw), 'raw' => $raw, 'error' => null];
        }
        if (preg_match('/\{.*\}/s', $raw, $m)) {
            $json = json_decode($m[0], true);
            if (is_array($json)) {
                return ['findings' => $this->toFindings($json), 'raw' => $m[0], 'error' => null];
            }
        }

        if ($exit !== 0 && $raw === '') {
            return ['findings' => [], 'raw' => null, 'error' => 'docker compose exec failed — is the wpcli service running? (docker compose up -d)'];
        }

        return ['findings' => [], 'raw' => $raw, 'error' => 'Could not parse plugin check output (exit ' . $exit . ').'];
    }

    /**
     * Parse the plugin-check 2.x output shape:
     *   FILE: path/to/file.php
     *   [{"line":0,"column":0,"type":"ERROR","code":"...","message":"..."}]
     *
     * @return Finding[]
     */
    private function parseFileBlocks(string $raw): array
    {
        $findings = [];
        $blocks = preg_split('/^FILE: /m', $raw, -1, PREG_SPLIT_NO_EMPTY);
        foreach ($blocks as $block) {
            $nl = strpos($block, "\n");
            if ($nl === false) {
                continue;
            }
            $file = trim(substr($block, 0, $nl));
            $body = trim(substr($block, $nl));
            $items = json_decode($body, true);
            if (!is_array($items)) {
                continue;
            }
            foreach ($items as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $type = strtoupper((string) ($item['type'] ?? 'warning'));
                $findings[] = new Finding(
                    $type === 'ERROR' ? Finding::ERROR : ($type === 'WARNING' ? Finding::WARNING : Finding::INFO),
                    $file,
                    (int) ($item['line'] ?? 0),
                    (string) ($item['code'] ?? 'plugin_check'),
                    (string) ($item['message'] ?? '')
                );
            }
        }
        return $findings;
    }

    /**
     * wp plugin check --format=json shape:
     * { "<file>": { "<line:col>": [ {"type":"ERROR|WARNING","code":"...","message":"..."}, ... ] } }
     * Newer versions may emit {"results": {...}} — both handled.
     *
     * @return Finding[]
     */
    private function toFindings(array $json): array
    {
        if (isset($json['results']) && is_array($json['results'])) {
            $json = $json['results'];
        }

        $findings = [];
        foreach ($json as $file => $locations) {
            if (!is_array($locations)) {
                continue;
            }
            foreach ($locations as $loc => $items) {
                $line = ctype_digit((string) explode(':', (string) $loc)[0]) ? (int) explode(':', (string) $loc)[0] : 0;
                foreach ((array) $items as $item) {
                    if (!is_array($item)) {
                        continue;
                    }
                    $type = strtoupper((string) ($item['type'] ?? 'warning'));
                    $findings[] = new Finding(
                        $type === 'ERROR' ? Finding::ERROR : ($type === 'WARNING' ? Finding::WARNING : Finding::INFO),
                        (string) $file,
                        $line,
                        (string) ($item['code'] ?? 'plugin_check'),
                        (string) ($item['message'] ?? '')
                    );
                }
            }
        }
        return $findings;
    }
}
