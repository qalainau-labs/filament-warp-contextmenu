<?php

// 自動生成: Warp monorepo の shared/tests/WarpDoctorTest.php から bin/sync-shared でコピーしたもの。直すときは shared/ のほうを直す。

use Filament\Facades\Filament;
use Filament\Panel;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Database\Schema\SQLiteBuilder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Qalainau\FilamentWarpContextMenu\Diagnostics\WarpDoctor;

/*
 * 共通の WarpDoctor（php artisan warp:doctor と about の「Warp」の節）のテスト。どのプラグインにも同じものが配られ、
 * bin/test-full で 4 つの DB に流れる。表を作らない（MySQL でトランザクションが切れる。作るのは SQLite だけの件）。ファイルは一時フォルダで作る。
 * 複数のプラグインを入れたアプリでの確かめは、開発用アプリ table の tests/Feature/WarpDoctorTest.php。
 */

beforeEach(function () {
    $this->doctorFiles = sys_get_temp_dir().'/warp-doctor-'.bin2hex(random_bytes(8));
    mkdir($this->doctorFiles);
});

afterEach(function () {
    DB::purge('warp_doctor_other');
    $files = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($this->doctorFiles, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );
    foreach ($files as $file) {
        if ($file->isDir()) {
            rmdir($file->getPathname());
        } else {
            unlink($file->getPathname());
        }
    }
    rmdir($this->doctorFiles);
});

it('checks supported Composer constraints', function ($constraint, $version, $expected) {
    expect(WarpDoctor::satisfies($constraint, $version))->toBe($expected);
})->with([
    ['^5.8.3', '5.12.1', true],
    ['^5.8.3', '5.8.2', false],
    ['^5.8.3', '6.0.0', false],
    ['^8.3', '8.4.15', true],
    ['>=4.4.2 <5', '4.4.8', true],
    ['^5.9 || ^6.0', '6.1', true],
    ['dev-main', 'dev-main', null],
]);

it('also checks constraints without composer semver', function ($constraint, $version, $expected) {
    $method = new ReflectionMethod(WarpDoctor::class, 'fallbackSatisfies');
    expect($method->invoke(null, $constraint, $version))->toBe($expected);
})->with([
    ['^5.8.3', '5.12.1', true],
    ['^5.8.3', '5.8.2', false],
    ['^5.8.3', '6.0.0', false],
    ['^8.3', '8.4.15', true],
    ['>=4.4.2 <5', '4.4.8', true],
    ['^5.9 || ^6.0', '6.1', true],
    ['dev-main', '1.0.0', null],
    ['~1.2.3', '1.3.0', false],
    ['v1.2.*@stable', 'v1.2.5-dev', true],
    ['>=1.2, <2', '1.5.0', true],
]);

it('compares published asset bytes and detects missing files', function () {
    $source = $this->doctorFiles.'/source';
    $public = $this->doctorFiles.'/public';
    file_put_contents($source, 'abc');
    file_put_contents($public, 'abc');
    expect(WarpDoctor::assetStatus([[$source, $public]]))->toBe(['checked' => 1, 'missing' => [], 'outdated' => []]);
    unlink($public);
    expect(WarpDoctor::assetStatus([[$source, $public]]))->toBe(['checked' => 1, 'missing' => [$public], 'outdated' => []]);
    file_put_contents($public, 'abd');
    expect(WarpDoctor::assetStatus([[$source, $public]]))->toBe(['checked' => 1, 'missing' => [], 'outdated' => [$public]]);
});

it('matches only complete published migration suffixes', function () {
    expect(WarpDoctor::pendingMigrations(
        ['create_warp_x_tables', 'add_warp_x', 'exact_name'],
        ['2026_01_01_000000_create_warp_x_tables', 'add_warp_x_more', 'exact_name'],
    ))->toBe(['add_warp_x']);
});

it('aggregates registrations while retaining the first doctor and one about section', function () {
    $first = app(WarpDoctor::REGISTERED);
    WarpDoctor::register(app(), 'qalainau/filament-warp-example-a', $this->doctorFiles);
    WarpDoctor::register(app(), 'qalainau/filament-warp-example-b', $this->doctorFiles);
    expect(app(WarpDoctor::REGISTERED))->toBe($first)
        ->and(app(WarpDoctor::PLUGINS))->toHaveKeys(['qalainau/filament-warp-example-a', 'qalainau/filament-warp-example-b'])
        ->and(array_keys(Artisan::all()))->toContain('warp:doctor');
    Artisan::call('about', ['--json' => true]);
    $json = Artisan::output();
    expect(json_decode($json, true, flags: JSON_THROW_ON_ERROR))->toHaveKey('warp')
        ->and(substr_count($json, '"warp":'))->toBe(1);
});

it('reports all five checks through the read-only command', function () {
    $sql = [];
    $writes = 0;
    DB::listen(function ($query) use (&$sql) {
        $sql[] = $query->sql;
    });
    Event::listen(KeyWritten::class, function () use (&$writes) {
        $writes++;
    });
    Artisan::call('warp:doctor', ['--json' => true]);
    $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    expect($report)->toHaveKey('plugins')
        ->and(array_column($report['checks'], 'key'))->toBe(['requirements', 'assets', 'migrations', 'tenancy', 'queue'])
        ->and($writes)->toBe(0)
        ->and($sql)->not->toBeEmpty();
    foreach ($sql as $query) {
        expect($query)->toMatch('/^\s*(select|pragma|show|with)\b/i');
    }
});

it('continues remaining checks when one check throws', function () {
    file_put_contents($this->doctorFiles.'/composer.json', '{bad json');
    WarpDoctor::register(app(), 'qalainau/filament-warp-broken', $this->doctorFiles);
    $report = WarpDoctor::report(app());
    expect($report['status'])->toBe('error')
        ->and($report['checks'][0]['status'])->toBe('error')
        ->and($report['checks'][0]['message'])->toStartWith('Syntax error') // PHP 8.6 から 'Syntax error near location 1:2'
        ->and(array_column($report['checks'], 'key'))->toBe(['requirements', 'assets', 'migrations', 'tenancy', 'queue']);
});

it('checks migrations on the selected connection and keeps the default connection unchanged', function () {
    $database = $this->doctorFiles.'/other.sqlite';
    touch($database);
    config(['database.connections.warp_doctor_other' => ['driver' => 'sqlite', 'database' => $database, 'prefix' => '', 'foreign_key_constraints' => true]]);
    Schema::connection('warp_doctor_other')->create('migrations', function ($table) {
        $table->id();
        $table->string('migration');
        $table->integer('batch');
    });
    $migration = '2026_01_01_000000_create_warp_doctor_probe_tables';
    DB::connection('warp_doctor_other')->table('migrations')->insert(['migration' => $migration, 'batch' => 1]);
    $plugin = $this->doctorFiles.'/probe';
    mkdir($plugin.'/database/migrations', recursive: true);
    file_put_contents($plugin.'/database/migrations/'.$migration.'.php', '<?php');
    WarpDoctor::register(app(), 'qalainau/filament-warp-doctor-probe', $plugin);

    Artisan::call('warp:doctor', ['--json' => true, '--database' => 'warp_doctor_other']);
    $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    $migrations = collect($report['checks'])->keyBy('key')['migrations'];
    expect($report['database'])->toBe('warp_doctor_other')
        ->and($migrations['message'])->toContain('Warp migration')
        ->and(array_values(array_filter($migrations['details'], fn (string $detail): bool => str_contains($detail, 'qalainau/filament-warp-doctor-probe'))))->toBe([]);

    Artisan::call('warp:doctor', ['--json' => true]);
    $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    $migrations = collect($report['checks'])->keyBy('key')['migrations'];
    expect($report['database'])->toBe(config('database.default'));
    // 既定の接続は今までどおり見る。repeater などは既定の接続に migrations 表が無い（テストで migrate しない）
    if (Schema::hasTable('migrations')) {
        expect($migrations['details'])->toContain('qalainau/filament-warp-doctor-probe: '.$migration);
    } else {
        expect($migrations['message'])->toBe('The migrations table does not exist. Run: php artisan migrate');
    }
});

it('counts rows without a tenant on the selected connection', function () {
    if (! app()->bound('filament')) {
        $this->markTestSkipped('Filament panels are not registered in this package\'s tests.');
    }
    $database = $this->doctorFiles.'/other.sqlite';
    touch($database);
    config(['database.connections.warp_doctor_other' => ['driver' => 'sqlite', 'database' => $database, 'prefix' => '', 'foreign_key_constraints' => true]]);
    Schema::connection('warp_doctor_other')->create('warp_doctor_probe_rows', function ($table) {
        $table->id();
        $table->nullableMorphs('tenant');
    });
    DB::connection('warp_doctor_other')->table('warp_doctor_probe_rows')->insert([['tenant_type' => null, 'tenant_id' => null], ['tenant_type' => null, 'tenant_id' => null]]);
    $panel = Mockery::mock(Panel::class);
    $panel->shouldReceive('hasTenancy')->andReturn(true);
    Filament::partialMock()->shouldReceive('getPanels')->andReturn(['team' => $panel]);

    Artisan::call('warp:doctor', ['--json' => true, '--database' => 'warp_doctor_other']);
    $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
    $tenancy = collect($report['checks'])->keyBy('key')['tenancy'];
    expect($tenancy['status'])->toBe('warning')
        ->and($tenancy['details'])->toBe(['warp_doctor_probe_rows: 2']);
});

it('rejects a connection that is not configured', function (bool $json) {
    expect(Artisan::call('warp:doctor', ['--database' => 'missing_connection', '--json' => $json]))->toBe(1)
        ->and(Artisan::output())->toContain('Database connection [missing_connection] is not configured.');
})->with([false, true]);

it('counts rows without a tenant once when another schema has a table with the same name', function () {
    // Laravel 12 からの getTables() は引数が無いと MySQL・PostgreSQL のほかのスキーマの表も返す（Warp Works ではテスト用の DB の写し 30 個で、
    // 同じ行が 30 回出た）。SQLite で、引数が無いときだけほかのスキーマの同じ名前の表を足す builder を使って、その形を作る。
    if (DB::getDriverName() !== 'sqlite') {
        $this->markTestSkipped('The other-schema copy is simulated with the SQLite schema builder.');
    }
    if (! app()->bound('filament')) {
        // repeater などはパネルの ServiceProvider をテストで入れていない（使う側は filament/filament を入れると自動で入る）
        $this->markTestSkipped('Filament panels are not registered in this package\'s tests.');
    }
    Schema::create('warp_doctor_probe', function ($table) {
        $table->id();
        $table->nullableMorphs('tenant');
    });
    DB::table('warp_doctor_probe')->insert([['tenant_type' => null, 'tenant_id' => null], ['tenant_type' => null, 'tenant_id' => null]]);
    $panel = Mockery::mock(Panel::class);
    $panel->shouldReceive('hasTenancy')->andReturn(true);
    Filament::partialMock()->shouldReceive('getPanels')->andReturn(['team' => $panel]);
    $real = app('db.schema');
    app()->instance('db.schema', new class(DB::connection()) extends SQLiteBuilder
    {
        public function getTables($schema = null)
        {
            $tables = parent::getTables($schema);
            foreach ($schema === null ? $tables : [] as $table) {
                if ($table['name'] === 'warp_doctor_probe') {
                    $tables[] = ['schema' => 'other_copy', 'schema_qualified_name' => 'other_copy.warp_doctor_probe'] + $table;
                }
            }

            return $tables;
        }
    });
    try {
        $tenancy = collect(WarpDoctor::report(app())['checks'])->keyBy('key')['tenancy'];
    } finally {
        app()->instance('db.schema', $real);
    }
    expect($tenancy['status'])->toBe('warning')
        ->and(array_values(array_filter($tenancy['details'], fn (string $detail): bool => str_starts_with($detail, 'warp_doctor_probe'))))->toBe(['warp_doctor_probe: 2']);
});
