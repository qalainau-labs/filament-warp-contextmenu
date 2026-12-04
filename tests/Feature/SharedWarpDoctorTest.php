<?php

// 自動生成: Warp monorepo の shared/tests/WarpDoctorTest.php から bin/sync-shared でコピーしたもの。直すときは shared/ のほうを直す。

use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Qalainau\FilamentWarpContextMenu\Diagnostics\WarpDoctor;

/*
 * 共通の WarpDoctor（php artisan warp:doctor と about の「Warp」の節）のテスト。どのプラグインにも同じものが配られ、
 * bin/test-full で 4 つの DB に流れる。表を作らない（MySQL でトランザクションが切れる）。ファイルは一時フォルダで作る。
 * 複数のプラグインを入れたアプリでの確かめは、開発用アプリ table の tests/Feature/WarpDoctorTest.php。
 */

beforeEach(function () {
    $this->doctorFiles = sys_get_temp_dir().'/warp-doctor-'.bin2hex(random_bytes(8));
    mkdir($this->doctorFiles);
});

afterEach(function () {
    foreach (glob($this->doctorFiles.'/*') ?: [] as $file) {
        unlink($file);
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
        ->and($report['checks'][0]['message'])->toBe('Syntax error')
        ->and(array_column($report['checks'], 'key'))->toBe(['requirements', 'assets', 'migrations', 'tenancy', 'queue']);
});
