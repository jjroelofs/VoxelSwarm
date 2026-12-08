<?php

declare(strict_types=1);

namespace Swarm\Adapters;

use Swarm\Logger;
use Swarm\Models\Setting;
use Symfony\Component\Process\Process;

/**
 * ApacheAdapter — One Apache vhost per instance, written by a root helper.
 *
 * The PHP user never writes web server config itself: it runs `sudo -n <helper> <action> ...` and the helper
 * (deploy/apache/voxelswarm-site) validates the arguments, writes the vhost, gets a Let's Encrypt certificate and
 * reloads Apache after a passing config test. VoxelSite's own .htaccess files stay in force (AllowOverride All).
 *
 * Config:
 *   helper — path of the helper, default /usr/local/sbin/voxelswarm-site.
 */
class ApacheAdapter implements ControlPanelAdapter
{
    private string $helper;

    public function __construct(array $config = [])
    {
        $this->helper = $config['helper'] ?? '' ?: '/usr/local/sbin/voxelswarm-site';
    }

    public function createSubdomain(string $slug, string $documentRoot): void
    {
        $this->run('create', $slug, $documentRoot);
    }

    public function removeSubdomain(string $slug): void
    {
        $this->run('remove', $slug);
    }

    public function pauseSubdomain(string $slug): void
    {
        $this->run('pause', $slug);
    }

    public function resumeSubdomain(string $slug): void
    {
        $this->run('resume', $slug);
    }

    public function addDomain(string $slug, string $domain): void
    {
        $this->run('domain-add', $slug, $domain);
    }

    public function removeDomain(string $slug, string $domain): void
    {
        $this->run('domain-remove', $slug, $domain);
    }

    public function verify(): array
    {
        try {
            $message = $this->run('check');
        } catch (\RuntimeException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
        $base = Setting::get('base_domain', '');
        if ($base === '' || !str_contains($message, '*.' . $base . ' ')) {
            return ['ok' => false, 'message' => "The helper serves another base domain than '{$base}': {$message}"];
        }
        return ['ok' => true, 'message' => $message];
    }

    private function run(string ...$args): string
    {
        $process = new Process(['sudo', '-n', $this->helper, ...$args]);
        $process->setTimeout(300);
        $process->run();
        $output = trim($process->getOutput() . "\n" . $process->getErrorOutput());
        if (!$process->isSuccessful()) {
            Logger::error('adapter', 'Apache helper failed', ['args' => $args, 'output' => $output]);
            throw new \RuntimeException("Apache helper '{$args[0]}' failed: {$output}");
        }
        Logger::info('adapter', 'Apache helper: ' . $args[0], ['args' => $args, 'output' => $output]);
        return $output;
    }
}
