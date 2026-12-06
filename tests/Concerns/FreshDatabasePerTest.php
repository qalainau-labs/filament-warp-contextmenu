<?php

// 自動生成: Warp monorepo の shared/php-test/FreshDatabasePerTest.php から bin/sync-shared でコピーしたもの。直すときは shared/ のほうを直す。

namespace Qalainau\FilamentWarpContextMenu\Tests\Concerns;

/**
 * 印：このテストのファイルは、件ごとに sqlite のメモリの DB を作り直す（ReusesInMemoryDatabase で持ち続けない）。
 *
 * 付けるファイル：migration を差し替える（databasePath・loadMigrationsFrom・publish した migration を読む）、
 * 接続を替える・足す、表の形を変えてコミットする、トランザクションの外で書く、など、前の件の DB をそのまま使うと
 * 結果が変わるもの。Pest は `uses(FreshDatabasePerTest::class);`、クラスのテストは `use FreshDatabasePerTest;`。
 *
 * 付け忘れても、件のあとに DB の形・連番が件の前と違えば ReusesInMemoryDatabase の見張りがその件を落とす。
 */
trait FreshDatabasePerTest {}
