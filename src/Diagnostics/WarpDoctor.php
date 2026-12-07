<?php

// 自動生成: Warp monorepo の shared/php/Diagnostics/WarpDoctor.php から bin/sync-shared でコピーしたもの。直すときは shared/ のほうを直す。

namespace Qalainau\FilamentWarpContextMenu\Diagnostics;

use Composer\InstalledVersions;
use Composer\Semver\Semver;
use Filament\Facades\Filament;
use Filament\Support\Facades\FilamentAsset;
use Illuminate\Console\Application as Artisan;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Schema\Builder;
use Illuminate\Foundation\Console\AboutCommand;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * `php artisan warp:doctor` と `php artisan about` の「Warp」の節。サポートに「動かない」と来たら、まずこの出力を貼ってもらう。
 * 読み取りだけ（DB・cache・ファイルに書かない）。調べるのは、プラグインと版・Filament と Livewire が各プラグインの require を満たすか・
 * filament:assets の流し忘れ（vendor の dist と public の写しのハッシュ）・migration の流し忘れ・テナントのない行・キュー。
 *
 * どのプラグインも packageBooted() で register() を呼ぶ。プラグインの一覧はコンテナの 1 つのキー（PLUGINS）に集め、
 * コマンドと about の節は最初に呼んだコピーだけが登録する（REGISTERED）。だから何個入れても 1 つずつで、どのコピーが
 * 登録しても入っている全部のプラグインを見る。プラグインの一覧を Composer に聞かないのは、Warp Suite（replace で入る）でも
 * 根のパス（composer.json・database/migrations）が分かるようにするため。
 *
 * @internal 公開 API ではない（どのリリースでも変わりうる）。使い方はコマンドのほう。
 */
class WarpDoctor
{
    /** 入っている Warp のプラグイン：[package => 根のパス]（名前空間に依らない文字列のキー）。 */
    public const string PLUGINS = 'qalainau.warp.doctor-plugins';

    /** コマンドと about の節を登録したコピーの WarpDoctor のクラス名。2 つめ以降のプラグインはここを見て登録しない。 */
    public const string REGISTERED = 'qalainau.warp.doctor';

    public static function register(Application $app, string $package, string $path): void
    {
        $plugins = $app->bound(self::PLUGINS) ? $app->make(self::PLUGINS) : [];
        $plugins[$package] = $path;
        $app->instance(self::PLUGINS, $plugins);

        if ($app->bound(self::REGISTERED)) {
            return;
        }

        $app->instance(self::REGISTERED, static::class);

        if ($app->runningInConsole()) {
            Artisan::starting(fn ($artisan) => $artisan->resolve(DoctorCommand::class));
            AboutCommand::add('Warp', fn (): array => static::about($app));
        }
    }

    public static function report(Application $app, ?string $connection = null): array
    {
        $plugins = static::plugins($app);
        $checks = [];
        foreach (['requirements', 'assets', 'migrations', 'tenancy', 'queue'] as $key) {
            try {
                $checks[] = ['key' => $key] + match ($key) {
                    'requirements' => static::requirements($app, $plugins),
                    'assets' => static::assets($app, $plugins),
                    'migrations' => static::migrations($app, $plugins, $connection),
                    'tenancy' => static::tenancy($app, $plugins, $connection),
                    'queue' => static::queue($app, $plugins),
                };
            } catch (Throwable $exception) {
                $checks[] = ['key' => $key] + static::check('error', preg_replace('/\s+/', ' ', $exception->getMessage()));
            }
        }
        $statuses = array_column($checks, 'status');

        return [
            'status' => in_array('error', $statuses, true) ? 'error' : (in_array('warning', $statuses, true) ? 'warning' : 'ok'),
            'environment' => ['php' => PHP_VERSION, 'laravel' => $app->version(), 'filament' => static::version('filament/filament') ?? static::version('filament/support'), 'livewire' => static::version('livewire/livewire')],
            'database' => $connection ?? $app['config']->get('database.default'),
            'plugins' => $plugins,
            'checks' => $checks,
        ];
    }

    public static function about(Application $app): array
    {
        $result = [];
        foreach (static::plugins($app) as $plugin) {
            $result[substr($plugin['package'], strpos($plugin['package'], '/') + 1)] = $plugin['version'] ?? 'Unknown';
        }
        try {
            $assets = static::assets($app, static::plugins($app));
            $result['Assets'] = $assets['status'] === 'ok' ? 'Published' : 'Missing or out of date (run php artisan filament:assets)';
        } catch (Throwable) {
            $result['Assets'] = 'Missing or out of date (run php artisan filament:assets)';
        }
        $result['Doctor'] = 'php artisan warp:doctor';

        return $result;
    }

    protected static function plugins(Application $app): array
    {
        $known = $app->bound(self::PLUGINS) ? $app->make(self::PLUGINS) : [];
        ksort($known);
        $plugins = [];
        foreach ($known as $package => $path) {
            $plugins[] = ['package' => $package, 'version' => static::version($package), 'path' => $path];
        }

        return $plugins;
    }

    protected static function version(string $package): ?string
    {
        try {
            return InstalledVersions::getPrettyVersion($package);
        } catch (Throwable) {
            return null;
        }
    }

    protected static function check(string $status, string $message, array $details = []): array
    {
        return compact('status', 'message', 'details');
    }

    protected static function requirements(Application $app, array $plugins): array
    {
        $errors = $unknown = [];
        foreach ($plugins as $plugin) {
            $file = $plugin['path'].'/composer.json';
            if (! is_file($file)) {
                continue;
            }
            $composer = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
            foreach ($composer['require'] ?? [] as $package => $constraint) {
                if (! preg_match('~^(php|filament/[^/]+|livewire/livewire|laravel/framework|illuminate/[^/]+)$~', $package)) {
                    continue;
                }
                $version = $package === 'php' ? PHP_VERSION : static::version($package);
                $satisfied = $version === null ? null : static::satisfies($constraint, $version);
                $detail = "{$plugin['package']} requires {$package} {$constraint}, installed ".($version ?? 'unknown');
                if ($satisfied === false) {
                    $errors[] = $detail;
                } elseif ($satisfied === null) {
                    $unknown[] = $detail;
                }
            }
        }

        return static::check($errors ? 'error' : ($unknown ? 'info' : 'ok'), $errors ? 'Some Warp requirements are not satisfied.' : ($unknown ? 'Some Warp requirements could not be verified.' : 'All Warp requirements are satisfied.'), [...$errors, ...$unknown]);
    }

    public static function satisfies(string $constraint, string $version): ?bool
    {
        if (! preg_match('/^v?\d+(?:\.\d+){0,3}(?:[-+].*)?$/', $version)) {
            return null;
        }
        if (class_exists(Semver::class)) {
            try {
                return Semver::satisfies($version, $constraint);
            } catch (Throwable) {
                return null;
            }
        }

        return static::fallbackSatisfies($constraint, $version);
    }

    protected static function fallbackSatisfies(string $constraint, string $version): ?bool
    {
        $version = preg_replace('/[-+].*$/', '', ltrim($version, 'v'));
        $version = implode('.', array_pad(explode('.', $version), 3, 0));
        $alternatives = [];
        foreach (explode('||', $constraint) as $branch) {
            $branch = preg_replace('/@\w+/', '', trim($branch));
            $branch = preg_replace('/([<>=~^]+)\s+/', '$1', $branch);
            $terms = preg_split('/[\s,]+/', $branch, flags: PREG_SPLIT_NO_EMPTY);
            $results = [];
            foreach ($terms as $term) {
                if ($term === '*') {
                    $results[] = true;

                    continue;
                }
                if (! preg_match('/^(\^|~|>=|<=|>|<|=)?v?(\d+(?:\.(?:\d+|\*)){0,2})(?:-[\w.-]+)?$/', $term, $match)) {
                    $results[] = null;

                    continue;
                }
                $operator = $match[1] ?: '=';
                $parts = explode('.', $match[2]);
                $wildcard = array_search('*', $parts, true);
                if ($wildcard !== false && ($operator !== '=' || count(array_unique(array_slice($parts, $wildcard))) !== 1)) {
                    $results[] = null;

                    continue;
                }
                $numbers = array_map('intval', $parts);
                $lower = implode('.', array_pad($numbers, 3, 0));
                if (in_array($operator, ['^', '~'], true) || $wildcard !== false) {
                    $index = $wildcard !== false ? $wildcard - 1 : ($operator === '~' ? (count($parts) >= 3 ? 1 : 0) : 0);
                    if ($operator === '^') {
                        while ($index < count($numbers) - 1 && $numbers[$index] === 0) {
                            $index++;
                        }
                    }
                    $upper = array_pad($numbers, 3, 0);
                    $upper[$index]++;
                    for ($i = $index + 1; $i < 3; $i++) {
                        $upper[$i] = 0;
                    }
                    $results[] = version_compare($version, $lower, '>=') && version_compare($version, implode('.', $upper), '<');
                } else {
                    $results[] = version_compare(implode('.', array_pad(explode('.', $version), 3, 0)), $lower, $operator);
                }
            }
            $alternatives[] = in_array(false, $results, true) ? false : (($results === [] || in_array(null, $results, true)) ? null : true);
        }

        return in_array(true, $alternatives, true) ? true : (in_array(null, $alternatives, true) ? null : false);
    }

    public static function assetStatus(iterable $pairs): array
    {
        $result = ['checked' => 0, 'missing' => [], 'outdated' => []];
        $algorithm = in_array('xxh128', hash_algos(), true) ? 'xxh128' : 'sha1';
        foreach ($pairs as [$source, $public]) {
            $result['checked']++;
            if (! is_file($public)) {
                $result['missing'][] = $public;
            } elseif (! is_file($source) || hash_file($algorithm, $source) !== hash_file($algorithm, $public)) {
                $result['outdated'][] = $public;
            }
        }

        return $result;
    }

    protected static function assets(Application $app, array $plugins): array
    {
        $pairs = [];
        $packages = array_column($plugins, 'package');
        foreach ([FilamentAsset::getAlpineComponents(), FilamentAsset::getScripts(), FilamentAsset::getStyles()] as $assets) {
            foreach ($assets as $asset) {
                if (in_array($asset->getPackage(), $packages, true) && ! $asset->isRemote()) {
                    $pairs[] = [$asset->getPath(), $asset->getPublicPath()];
                }
            }
        }
        $status = static::assetStatus($pairs);
        $details = [];
        foreach (['missing', 'outdated'] as $kind) {
            foreach ($status[$kind] as $path) {
                $details[] = $kind.' public/'.ltrim(substr($path, strlen($app->publicPath())), '/\\');
            }
        }
        $count = count($details);

        return static::check($count ? 'error' : 'ok', $count ? "{$count} of {$status['checked']} Warp asset files are missing or out of date. Run: php artisan filament:assets" : "All {$status['checked']} Warp asset files are published and up to date.", $details);
    }

    public static function pendingMigrations(array $names, array $ran): array
    {
        return array_values(array_filter($names, function (string $name) use ($ran): bool {
            foreach ($ran as $migration) {
                if ($migration === $name || str_ends_with($migration, '_'.$name)) {
                    return false;
                }
            }

            return true;
        }));
    }

    protected static function migrations(Application $app, array $plugins, ?string $connection = null): array
    {
        $table = $app['config']->get('database.migrations', 'migrations');
        $table = is_array($table) ? ($table['table'] ?? 'migrations') : $table;
        if (! Schema::connection($connection)->hasTable($table)) {
            return static::check('error', 'The migrations table does not exist. Run: php artisan migrate');
        }
        $ran = DB::connection($connection)->table($table)->pluck('migration')->all();
        $details = [];
        foreach ($plugins as $plugin) {
            $names = [];
            foreach (glob($plugin['path'].'/database/migrations/*') ?: [] as $file) {
                if (preg_match('/\.php(?:\.stub)?$/', $file)) {
                    $names[] = preg_replace('/\.php(?:\.stub)?$/', '', basename($file));
                }
            }
            foreach (static::pendingMigrations($names, $ran) as $name) {
                $details[] = "{$plugin['package']}: {$name}";
            }
        }
        $count = count($details);

        return static::check($count ? 'error' : 'ok', $count ? "{$count} Warp ".($count === 1 ? 'migration has' : 'migrations have').' not run. Run: php artisan migrate' : 'All Warp migrations have run.', $details);
    }

    protected static function tenancy(Application $app, array $plugins, ?string $connection = null): array
    {
        if (! class_exists(Filament::class)) {
            return static::check('info', 'Filament panels are not available.');
        }
        $panels = collect(Filament::getPanels());
        if (! $panels->contains(fn ($panel): bool => $panel->hasTenancy())) {
            return static::check('info', 'No panel uses tenancy.');
        }
        // テナントのないパネルもあれば、そこで保存した行はテナントが無くて正しい（警告にしない）
        $plain = $panels->reject(fn ($panel): bool => $panel->hasTenancy())->map(fn ($panel): string => $panel->getId())->values()->all();
        $details = [];
        $total = 0;
        $prefix = DB::connection($connection)->getTablePrefix();
        foreach (static::currentTables($connection) as $table) {
            $name = $table['name'];
            if ($prefix !== '' && str_starts_with($name, $prefix)) {
                $name = substr($name, strlen($prefix));
            }
            if (! str_starts_with($name, 'warp_') || ! Schema::connection($connection)->hasColumns($name, ['tenant_type', 'tenant_id'])) {
                continue;
            }
            $count = DB::connection($connection)->table($name)->whereNull('tenant_type')->whereNull('tenant_id')->count();
            if ($count > 0) {
                $total += $count;
                $details[] = "{$name}: {$count}";
            }
        }

        if ($total === 0) {
            return static::check('ok', 'All saved Warp rows have a tenant.');
        }

        if ($plain !== []) {
            return static::check('info', "{$total} saved Warp rows have no tenant. That is expected for rows saved in panels without tenancy (".implode(', ', $plain).'). If they should belong to a tenant, run: php artisan warp:assign-tenant <tenant model> <id> --dry-run', $details);
        }

        return static::check('warning', "{$total} saved Warp rows have no tenant, so tenant panels do not show them. Run: php artisan warp:assign-tenant <tenant model> <id> --dry-run", $details);
    }

    /**
     * 今の接続の DB（スキーマ）の表だけ。Laravel 12 からの getTables() は引数が無いと MySQL・PostgreSQL のほかのスキーマの表も返し、
     * 同じ名前の表（テスト用の DB の写しなど）が並ぶ。数えるのは名前だけで今の DB なので、同じ行がスキーマの数だけ出ていた。
     * getCurrentSchemaName() の無い Laravel 11 の getTables() は今の DB だけを返す。
     */
    protected static function currentTables(?string $connection = null): array
    {
        // 既定の接続は今までどおり Schema のファサード（db.schema）から。--database のときだけその接続の builder
        /** @var Builder $schema */
        $schema = $connection === null ? Schema::getFacadeRoot() : Schema::connection($connection);
        // warp-schema-scope: getCurrentSchemaName() の無い Laravel 11 の getTables() は今の DB だけを返す
        // @phpstan-ignore function.alreadyNarrowedType (Laravel 11 の Builder には無い)
        $tables = method_exists($schema, 'getCurrentSchemaName') ? $schema->getTables($schema->getCurrentSchemaName()) : $schema->getTables();

        return array_values(array_column($tables, null, 'name'));
    }

    protected static function queue(Application $app, array $plugins): array
    {
        $config = $app['config'];
        $driver = $config->get('queue.connections.'.$config->get('queue.default').'.driver', 'unknown');
        $status = $driver === 'sync' ? 'info' : 'ok';
        $message = $driver === 'sync' ? 'QUEUE_CONNECTION is sync: queued work (imports, reminders, exports) runs inside the web request.' : "Queue driver: {$driver}.";
        $details = [];
        if (in_array($config->get('queue.failed.driver'), ['database', 'database-uuids'], true)) {
            $connection = DB::connection($config->get('queue.failed.database'));
            $table = $config->get('queue.failed.table', 'failed_jobs');
            if ($connection->getSchemaBuilder()->hasTable($table)) {
                $total = $connection->table($table)->count();
                $warp = $connection->table($table)->where('payload', 'like', '%Qalainau%')->count();
                $details[] = "{$total} failed jobs in total; {$warp} failed Warp jobs.";
                if ($warp > 0) {
                    $status = 'warning';
                    $message = "{$warp} failed Warp ".($warp === 1 ? 'job' : 'jobs').'. See: php artisan queue:failed';
                }
            }
        }

        return static::check($status, $message, $details);
    }
}
