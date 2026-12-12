<?php

// 自動生成: Warp monorepo の shared/php-test/deprecation-guard.php から bin/sync-shared でコピーしたもの。直すときは shared/ のほうを直す。

/*
 * プラグインの本体（src）が出した PHP の非推奨（E_DEPRECATED・E_USER_DEPRECATED）で、テストを落とす
 * （2026-12-13：shared/docs/test-escapes.md の [依存]）。
 *
 * PHP は新しいバージョンで、前から動いていた呼び方を非推奨にする（8.4：fputcsv() に $escape を渡さない、型に ? の無い null の既定値）。
 * Laravel のアプリではテストでも本番でも、非推奨は HandleExceptions が受けて既定では捨てるので、テストは通り続ける。
 * 本番では 1 回ごとにエラー処理を通り、10 万行の CSV の書き出しが 2 倍遅くなっていた（1 行につき約 25 µs）。
 *
 * 見るのは、出した場所が本体（src）のファイルのものだけ。vendor（Filament・Laravel）やテストのコードが出した非推奨では落とさない
 * （依存の新しいバージョンは bin/test-latest・bin/test-canary が見る）。
 *
 * 使うとき：プラグインの tests/Pest.php で `require_once __DIR__.'/Support/deprecation-guard.php';`
 * （bin/sync-shared が tests/Support/ に置き、bin/check-plugins が Pest.php に求める）。
 * わざと非推奨を出すテストは、その中で warpAllowOwnDeprecations() を呼ぶ。
 */
if (! function_exists('warpOwnDeprecationHandler')) {
    /**
     * @param  array<int, string>  $found
     */
    function warpOwnDeprecationHandler(string $src, array &$found, ?callable $previous): Closure
    {
        return static function (int $level, string $message, string $file = '', int $line = 0) use ($src, &$found, $previous): bool {
            if (($level & (E_DEPRECATED | E_USER_DEPRECATED)) !== 0 && str_starts_with($file, $src)) {
                $found[] = $message.'（'.substr($file, strlen($src) + 1).':'.$line.'）';

                return true;
            }

            return $previous !== null ? (bool) $previous($level, $message, $file, $line) : false;
        };
    }

    function warpAllowOwnDeprecations(): void
    {
        $GLOBALS['warpOwnDeprecationsAllowed'] = true;
    }

    function warpOwnDeprecationsMessage(array $found): string
    {
        $found = array_values(array_unique($found));

        return 'プラグインの本体（src）が PHP の非推奨を出した（お客さんのアプリでは呼ぶたびにエラー処理を通る。呼び方を直す）：'
            ."\n- ".implode("\n- ", array_slice($found, 0, 5))
            .(count($found) > 5 ? "\n…ほか ".(count($found) - 5).' 件' : '');
    }
}

if (function_exists('uses') && ! defined('WARP_DEPRECATION_GUARD')) {
    define('WARP_DEPRECATION_GUARD', true);

    $warpGuardSrc = realpath(dirname(__DIR__, 2).'/src') ?: dirname(__DIR__, 2).'/src';

    uses()->beforeEach(function () use ($warpGuardSrc): void {
        $GLOBALS['warpOwnDeprecations'] = [];
        $GLOBALS['warpOwnDeprecationsAllowed'] = false;

        // アプリを作ったあと（Laravel の HandleExceptions の上）に置く。前の受け手にはそのまま渡す
        $previous = set_error_handler(static fn (): bool => false);
        restore_error_handler();
        set_error_handler(warpOwnDeprecationHandler($warpGuardSrc, $GLOBALS['warpOwnDeprecations'], $previous));
    })->afterEach(function (): void {
        restore_error_handler();

        $found = $GLOBALS['warpOwnDeprecations'] ?? [];
        $GLOBALS['warpOwnDeprecations'] = [];

        if ($found !== [] && ! ($GLOBALS['warpOwnDeprecationsAllowed'] ?? false)) {
            $this->fail(warpOwnDeprecationsMessage($found));
        }
    })->in(dirname(__DIR__));
}
