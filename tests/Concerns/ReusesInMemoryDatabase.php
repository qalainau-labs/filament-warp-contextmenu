<?php

// 自動生成: Warp monorepo の shared/php-test/ReusesInMemoryDatabase.php から bin/sync-shared でコピーしたもの。直すときは shared/ のほうを直す。

namespace Qalainau\FilamentWarpContextMenu\Tests\Concerns;

use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Orchestra\Testbench\Attributes\ResetRefreshDatabaseState;
use PDO;
use PHPUnit\Framework\AssertionFailedError;

/**
 * sqlite のメモリの DB を、テストのファイル（クラス）の間は持ち続ける。件ごとの戻しは RefreshDatabase のトランザクションに任せる。
 *
 * なぜ：Testbench は sqlite :memory: のとき件ごとに RefreshDatabaseState を消すので、1 件ごとに migrate していた
 * （markup で 1 件 5.9 ms、2,074 件で CPU 約 13 秒。2026-12-06）。ファイルの最初と最後では今までどおり消す。
 *
 * 持ち続けないとき（今までどおり件ごとに作り直す）：
 * - ファイルに FreshDatabasePerTest の印がある
 * - 環境変数 WARP_TEST_FRESH_DB=1（持ち続けたせいで落ちるのかを比べる・前後の時間を測るとき）
 * - sqlite :memory: 以外（WARP_<DIR>_TEST_DB=mysql など。こちらは Laravel のふつうの「migrate 1 回＋トランザクション」のまま）
 * - その件が databasePath・loadMigrationsFrom() で migration を差し替えた、トランザクションの接続が既定の 1 つでない
 *
 * 見張り：持ち続けた件のあと（tearDown の最後、トランザクションを戻したあと）、DB の形（PRAGMA schema_version）・連番（sqlite_sequence）が
 * 件の前と違う、またはトランザクションが開いたままなら、その件を落とし、次の件は作り直す。印の付け忘れに気づくため。
 *
 * 使うとき：プラグインの tests/TestCase.php で `use RefreshDatabase, ReusesInMemoryDatabase;`
 * （bin/sync-shared が tests/Concerns/ に置く）。TestCase に tearDown・tearDownInteractsWithMigrations・tearDownAfterClass を書かない
 * （書くとトレイトの方が黙って使われなくなる）。
 */
trait ReusesInMemoryDatabase
{
    /**
     * 持ち続けている DB の、件の前の姿。
     *
     * @var array{class: string, pdo: int, fingerprint: string}|null
     */
    private static ?array $warpReusedDatabaseBaseline = null;

    /** この件の DB を持ち続けたら、その接続の名前（tearDown の最後に見張る）。 */
    private ?string $warpReusedConnection = null;

    /**
     * 件の始め（RefreshDatabase がトランザクションを始めたあと）に、持ち続ける DB の姿を覚える。
     */
    protected function setUpReusesInMemoryDatabase(): void
    {
        $pdo = $this->warpReusedPdo();

        if ($pdo === null) {
            return;
        }

        $baseline = self::$warpReusedDatabaseBaseline;

        if ($baseline === null || $baseline['class'] !== static::class || $baseline['pdo'] !== spl_object_id($pdo)) {
            self::$warpReusedDatabaseBaseline = ['class' => static::class, 'pdo' => spl_object_id($pdo), 'fingerprint' => $this->warpDatabaseFingerprint($pdo)];
        }
    }

    protected function canReuseInMemoryDatabase(): bool
    {
        $default = config('database.default');

        return is_string($default)
            && ! filter_var(getenv('WARP_TEST_FRESH_DB'), FILTER_VALIDATE_BOOL)
            && static::usesRefreshDatabaseTestingConcern()
            && ! static::usesTestingConcern(FreshDatabasePerTest::class)
            && $this->warpDatabasePath() === null
            && (! property_exists($this, 'cachedTestMigratorProcessors') || $this->cachedTestMigratorProcessors === [])
            && config("database.connections.{$default}.driver") === 'sqlite'
            && config("database.connections.{$default}.database") === ':memory:'
            && $this->connectionsToTransact() === [$default]
            && isset(RefreshDatabaseState::$inMemoryConnections[$default]);
    }

    /**
     * Testbench はここで RefreshDatabaseState を消す（PDO を捨て、次の件で migrate し直す）。持ち続ける件では消さない。
     * RefreshDatabase のトランザクションの戻しは、まだ済んでいない（Testbench は beforeApplicationDestroyed を後ろから呼ぶ）ので、
     * 見張りは tearDown() の最後でする。
     */
    protected function tearDownInteractsWithMigrations(): void
    {
        if ($this->canReuseInMemoryDatabase()) {
            $this->warpReusedConnection = config('database.default');

            return;
        }

        parent::tearDownInteractsWithMigrations();

        if (RefreshDatabaseState::$inMemoryConnections !== []) {
            self::$warpReusedDatabaseBaseline = null;
            ResetRefreshDatabaseState::run();
        }
    }

    /**
     * 全部の片付け（トランザクションの戻し）のあとに見張る。TestCase に tearDown() を書くと、これが動かなくなる。
     */
    protected function tearDown(): void
    {
        parent::tearDown();

        $connection = $this->warpReusedConnection;
        $this->warpReusedConnection = null;

        if ($connection !== null) {
            $this->warpAssertReusedDatabaseUnchanged($connection);
        }
    }

    public static function tearDownAfterClass(): void
    {
        try {
            parent::tearDownAfterClass();
        } finally {
            self::$warpReusedDatabaseBaseline = null;
            ResetRefreshDatabaseState::run();
        }
    }

    /**
     * migration を差し替えるテストの databasePath（プラグインによって static のことがある。import）。
     */
    private function warpDatabasePath(): ?string
    {
        if (! property_exists($this, 'databasePath')) {
            return null;
        }

        return (new \ReflectionProperty($this, 'databasePath'))->isStatic() ? static::$databasePath : $this->databasePath;
    }

    private function warpReusedPdo(?string $connection = null): ?PDO
    {
        if ($connection === null) {
            $connection = config('database.default');

            if (! is_string($connection) || config("database.connections.{$connection}.database") !== ':memory:') {
                return null;
            }
        }

        $pdo = RefreshDatabaseState::$inMemoryConnections[$connection] ?? null;

        return $pdo instanceof PDO ? $pdo : null;
    }

    private function warpDatabaseFingerprint(PDO $pdo): string
    {
        $fingerprint = 'schema '.$pdo->query('PRAGMA schema_version')->fetchColumn();

        if ($pdo->query("SELECT 1 FROM sqlite_master WHERE type = 'table' AND name = 'sqlite_sequence'")->fetchColumn()) {
            foreach ($pdo->query('SELECT name, seq FROM sqlite_sequence ORDER BY name')->fetchAll(PDO::FETCH_NUM) as [$table, $seq]) {
                $fingerprint .= " {$table}={$seq}";
            }
        }

        return $fingerprint;
    }

    private function warpAssertReusedDatabaseUnchanged(string $connection): void
    {
        $pdo = $this->warpReusedPdo($connection);
        $baseline = self::$warpReusedDatabaseBaseline;

        if ($pdo === null || $baseline === null || $baseline['class'] !== static::class || $baseline['pdo'] !== spl_object_id($pdo)) {
            return;
        }

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
            $problem = 'トランザクションが開いたまま残った（件の中でアプリ・接続を作り直した、など）';
        } elseif (($now = $this->warpDatabaseFingerprint($pdo)) !== $baseline['fingerprint']) {
            $problem = "件のあとの DB が件の前と違う（表の形を変えてコミットした・トランザクションの外で書いた・migration を流した、など）。前：{$baseline['fingerprint']} ／ あと：{$now}";
        } else {
            return;
        }

        self::$warpReusedDatabaseBaseline = null;
        ResetRefreshDatabaseState::run();

        throw new AssertionFailedError("sqlite のメモリの DB を持ち続けた件で、{$problem}。このファイルの先頭に uses(FreshDatabasePerTest::class);（クラスのテストは use FreshDatabasePerTest;）を付けるか、件の中で DB を元に戻す（tests/Concerns/ReusesInMemoryDatabase.php）。");
    }
}
