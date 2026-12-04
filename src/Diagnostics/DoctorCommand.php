<?php

// 自動生成: Warp monorepo の shared/php/Diagnostics/DoctorCommand.php から bin/sync-shared でコピーしたもの。直すときは shared/ のほうを直す。

namespace Qalainau\FilamentWarpContextMenu\Diagnostics;

use Illuminate\Console\Command;

/**
 * `php artisan warp:doctor [--json]`。中身は WarpDoctor::report()。出力は英語だけ（Laravel の about と同じく訳さない）。
 * error があれば終了コード 1（デプロイのあとに流しても使える）。
 *
 * @internal 公開 API ではない（どのリリースでも変わりうる）。
 */
class DoctorCommand extends Command
{
    protected $signature = 'warp:doctor {--json : Print the report as JSON}';

    protected $description = 'Check the installed Warp plugins: versions, assets, migrations, tenancy and queue (read-only)';

    public function handle(): int
    {
        $doctor = $this->laravel->make(WarpDoctor::REGISTERED);
        $report = $doctor::report($this->laravel);
        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

            return $report['status'] === 'error' ? self::FAILURE : self::SUCCESS;
        }
        $this->components->info('Environment');
        foreach ($report['environment'] as $name => $version) {
            $this->components->twoColumnDetail(match ($name) {
                'php' => 'PHP', 'laravel' => 'Laravel', 'filament' => 'Filament', 'livewire' => 'Livewire', default => (string) $name,
            }, $version ?? 'Unknown');
        }
        $this->components->info('Plugins');
        foreach ($report['plugins'] as $plugin) {
            $this->components->twoColumnDetail($plugin['package'], $plugin['version'] ?? 'Unknown');
        }
        $this->components->info('Checks');
        $problems = 0;
        foreach ($report['checks'] as $check) {
            $color = match ($check['status']) {
                'error' => 'red', 'warning' => 'yellow', 'info' => 'blue', default => 'green',
            };
            $this->components->twoColumnDetail($check['key'], '<fg='.$color.'>'.strtoupper($check['status']).'</>');
            $this->line('  '.$check['message']);
            foreach ($check['details'] as $detail) {
                $this->line('    '.$detail);
            }
            $problems += in_array($check['status'], ['error', 'warning'], true) ? 1 : 0;
        }
        $this->newLine();
        $this->line($problems ? "Found {$problems} ".($problems === 1 ? 'problem' : 'problems').'. Paste this output when you ask for support.' : 'No problems found.');

        return $report['status'] === 'error' ? self::FAILURE : self::SUCCESS;
    }
}
