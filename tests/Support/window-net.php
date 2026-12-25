<?php

// 自動生成: Warp monorepo の shared/php-test/window-net.php から bin/sync-shared でコピーしたもの。直すときは shared/ のほうを直す。

/*
 * 「開いたままの窓の保存が同僚の変更を消す」などの穴を、新しい窓が入っても落とす網の、読む側（2026-12-25、穴 33 件）。
 * プラグインの試験（tests/Feature/SharedWindowNetTest.php）と bin/check-windows の両方が使う。PHP だけで動く。
 *
 * - windows()：値を入れて開く窓（fillForm・mountUsing・mutateRecordDataUsing・form->fill(値)）と保存のメソッドを数え上げる
 * - risks()：確かに危ない書き方だけを見つける
 *
 * 各プラグインの tests/window-net.php に、窓ごとの流し方か、登録した試験か、理由つきの例外を書く。
 */

if (class_exists('WarpWindowNet', false)) {
    return;
}

final class WarpWindowNet
{
    private const PREFILL = ['fillForm', 'mountUsing', 'mutateRecordDataUsing'];

    private const SAVE = '/^(save|update|move|rename|set|store|apply|sync|put|reorder|assign|change|toggle)([A-Z]|$)/';

    /** @return array<string, int> 「src からのパス::関数[:Action の名前]」 => 行 */
    public static function windows(string $src): array
    {
        $found = [];

        foreach (self::files($src) as $relative => $code) {
            $tokens = self::tokens($code);
            $functions = self::functions($tokens);

            foreach ($tokens as $i => $token) {
                if ($token['id'] !== T_STRING || ! in_array($tokens[$i - 1]['text'] ?? '', ['->', '?->'], true) || ($tokens[$i + 1]['text'] ?? '') !== '(') {
                    continue;
                }

                $name = $token['text'];
                $prefill = in_array($name, self::PREFILL, true)
                    // $this->form->fill([...])：値を入れて開くページの欄（引数なしは新しい欄を空にするだけ）
                    || ($name === 'fill' && ($tokens[$i - 2]['text'] ?? '') === 'form' && ($tokens[$i + 2]['text'] ?? '') !== ')');

                if (! $prefill) {
                    continue;
                }

                $function = self::enclosing($functions, $i);
                $key = $relative.'::'.($function['name'] ?? '(top)');

                if (($action = self::actionName($tokens, $function['start'] ?? 0, $i)) !== null) {
                    $key .= ':'.$action;
                }

                self::add($found, $key, $token['line']);
            }

            // 画面から呼ばれる保存のメソッド（ページ・Livewire・部品の public メソッド）
            if (! preg_match('#(^|/)(Pages|Concerns|Livewire|Widgets)/|^(Scheduler|Floor|Pivot|Sheet)\.php$|^Forms/[A-Z][A-Za-z]+\.php$#', $relative)) {
                continue;
            }

            foreach ($functions as $function) {
                // warpMarkupSaveShapes のような部品の接頭辞を外して見る
                $verb = lcfirst((string) preg_replace('/^warp([A-Z][a-z]+)??(?=(Save|Update|Move|Rename|Set|Store|Apply|Sync|Put|Reorder|Assign|Change|Toggle)([A-Z]|$))/', '', $function['name']));

                if (! $function['public'] || ! preg_match(self::SAVE, $verb) || in_array($function['returns'], ['static', 'self'], true)
                    // Action を組み立てるだけの関数（窓は中の fillForm で数える）
                    || str_ends_with($function['name'], 'Action')) {
                    continue;
                }

                self::add($found, $relative.'::'.$function['name'].'()', $tokens[$function['start']]['line']);
            }
        }

        ksort($found);

        return $found;
    }

    /** @return array<string, string> 「決まり@src からのパス::関数」 => 何が危ないか */
    public static function risks(string $package): array
    {
        $risks = [];

        // ファイルを直接消す関数（取引の中から 1 段先で呼ぶ形を追う）
        $deleters = [];

        foreach (self::files($package.'/src') as $relative => $code) {
            $tokens = self::tokens($code);
            $functions = self::functions($tokens);
            $deferred = self::arguments($tokens, fn (int $i): bool => $tokens[$i]['text'] === 'afterCommit');

            foreach ($tokens as $i => $token) {
                if (self::deletesFile($tokens, $i) && ! self::inside($deferred, $i) && ($function = self::enclosing($functions, $i)) !== null) {
                    $deleters[basename($relative, '.php').'::'.$function['name']] = true;
                }
            }
        }

        foreach (self::files($package.'/src') as $relative => $code) {
            $tokens = self::tokens($code);
            $functions = self::functions($tokens);
            $spans = [
                'try' => self::blocks($tokens, fn (int $i): bool => $tokens[$i]['id'] === T_TRY),
                'loop' => array_merge(
                    self::blocks($tokens, fn (int $i): bool => in_array($tokens[$i]['id'], [T_FOREACH, T_FOR, T_WHILE], true)),
                    self::arguments($tokens, fn (int $i): bool => $tokens[$i]['text'] === 'each' && ($tokens[$i - 1]['text'] ?? '') === '->'),
                ),
                'transaction' => self::arguments($tokens, fn (int $i): bool => $tokens[$i]['text'] === 'transaction'),
                'afterCommit' => self::arguments($tokens, fn (int $i): bool => $tokens[$i]['text'] === 'afterCommit'),
                'deleteHook' => self::arguments($tokens, fn (int $i): bool => in_array($tokens[$i]['text'], ['deleting', 'deleted'], true) && ($tokens[$i - 1]['text'] ?? '') === '::'),
            ];
            $add = function (string $rule, int $i, string $why) use (&$risks, $functions, $relative, $tokens): void {
                $function = self::enclosing($functions, $i)['name'] ?? '(top)';
                $risks["{$rule}@{$relative}::{$function}"] = $why.'（'.$relative.':'.$tokens[$i]['line'].'）';
            };

            foreach ($tokens as $i => $token) {
                if ($token['id'] !== T_STRING || ($tokens[$i + 1]['text'] ?? '') !== '(') {
                    continue;
                }

                $name = $token['text'];
                $before = $tokens[$i - 1]['text'] ?? '';

                // 1 人への知らせが失敗すると残りに届かない
                if (in_array($name, ['notify', 'notifyNow', 'sendToDatabase'], true) && in_array($before, ['->', '?->'], true)
                    && self::inside($spans['loop'], $i) && ! self::inside($spans['try'], $i)) {
                    $add('loop-notify', $i, "繰り返しの中の {$name}() に try が無い（1 人の失敗で残りに届かない）");
                }

                // rollback してもファイルは戻らない
                $statement = self::statement($tokens, $i);
                $deletesFile = self::deletesFile($tokens, $i)
                    || ($before === '::' && isset($deleters[ltrim($tokens[$i - 2]['text'] ?? '', '\\').'::'.$name]));

                if ($deletesFile && (self::inside($spans['transaction'], $i) || self::inside($spans['deleteHook'], $i)) && ! self::inside($spans['afterCommit'], $i)) {
                    $add('delete-file-in-transaction', $i, '取引の中（か削除のフック）でファイルを消している。DB::afterCommit() の中で消す');
                }

                // 全部消して作り直す（同僚が足した行が消える）
                if ($name === 'delete' && preg_match('/^\\\\?([A-Z]\w*)::(query\(\)->)?(where\w*\(.*\)->)*delete$/s', preg_replace('/\s+/', '', $statement), $match)) {
                    $function = self::enclosing($functions, $i);
                    $rest = implode('', array_column(array_slice($tokens, $i, ($function['end'] ?? $i) - $i), 'text'));

                    if (preg_match('/(foreach|->each\().*\b'.$match[1].'::(query\(\)->)?(create|forceCreate|insert)\(/s', $rest)) {
                        $add('delete-and-recreate', $i, "{$match[1]} を全部消して作り直している（同僚が足した行が消える）。足した・直した・消した行だけ書く");
                    }
                }
            }

            // 打った値をそのまま変更の履歴に書く（hashed・encrypted の平文が残る）
            if (preg_match('/\b\w*(History|Change)::(query\(\)->)?(create|forceCreate|insert)\(/', $code, $match, PREG_OFFSET_CAPTURE)
                && preg_match("/'(old|new|before|after|changes)'\s*=>/", $code)
                && ! preg_match('/HistorySecrets|getHidden\(|hashed|encrypted/', $code)) {
                $line = substr_count(substr($code, 0, $match[0][1]), "\n") + 1;
                $risks["secret-in-history@{$relative}"] = "変更の前後の値を履歴に書くのに、hashed・encrypted・隠す列を見ていない（{$relative}:{$line}）";
            }
        }

        ksort($risks);

        return $risks;
    }

    private static function deletesFile(array $tokens, int $i): bool
    {
        return $tokens[$i]['id'] === T_STRING && in_array($tokens[$i]['text'], ['delete', 'deleteDirectory'], true) && ($tokens[$i + 1]['text'] ?? '') === '('
            && preg_match('/\bStorage::|->disk\(|::disk\(/', self::statement($tokens, $i)) === 1;
    }

    /** @return array{windows: array<string, array<string, mixed>>, except: array<string, string>, risks: array<string, string>} */
    public static function declarations(string $tests): array
    {
        static $loaded = [];
        $declared = $loaded[$tests] ??= is_file($tests.'/window-net.php') ? require $tests.'/window-net.php' : [];

        return $declared + ['windows' => [], 'except' => [], 'risks' => []];
    }

    /** 宣言と src の食い違い（宣言の無い窓・消えた窓の宣言・空の理由・無い試験・例外の無い危ない書き方）。 @return list<string> */
    public static function problems(string $package): array
    {
        $tests = $package.'/tests';
        $declared = self::declarations($tests);
        $windows = self::windows($package.'/src');
        $risks = self::risks($package);
        $problems = [];

        foreach ($windows as $key => $line) {
            if (! isset($declared['windows'][$key]) && ! isset($declared['except'][$key])) {
                $problems[] = "宣言も試験も無い窓：{$key}（{$line} 行目）。tests/window-net.php に流し方・試験・理由つきの例外のどれかを足す";
            }
        }

        foreach (array_keys($declared['windows'] + $declared['except']) as $key) {
            if (! isset($windows[$key])) {
                $problems[] = "src に無い窓が tests/window-net.php に残っている：{$key}";
            }
        }

        foreach ($declared['except'] + $declared['risks'] as $key => $reason) {
            if (! is_string($reason) || trim($reason) === '') {
                $problems[] = "例外に理由が無い：{$key}";
            }
        }

        foreach ($declared['windows'] as $key => $window) {
            foreach (isset($window['test']) ? (array) $window['test'] : [] as $file => $title) {
                $code = is_file($tests.'/'.$file) ? (string) file_get_contents($tests.'/'.$file) : '';
                $at = strpos($code, $title);
                $next = $at === false ? false : preg_match('/^(it|test)\(/m', $code, $match, PREG_OFFSET_CAPTURE, $at);
                $body = $at === false ? '' : substr($code, $at, $next ? $match[0][1] - $at : null);

                if ($at === false || str_contains($body, '->skip(')) {
                    $problems[] = "{$key} が指す試験が無いか skip：{$file}「{$title}」";
                }
            }
        }

        foreach ($risks as $key => $why) {
            if (! isset($declared['risks'][$key])) {
                $problems[] = "危ない書き方 {$key}：{$why}";
            }
        }

        foreach (array_keys($declared['risks']) as $key) {
            if (! isset($risks[$key])) {
                $problems[] = "もう当たらない例外が tests/window-net.php に残っている：{$key}";
            }
        }

        return $problems;
    }

    /** @return iterable<string, string> */
    private static function files(string $src): iterable
    {
        if (! is_dir($src)) {
            return;
        }

        $files = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($src, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() === 'php') {
                $files[str_replace('\\', '/', substr($file->getPathname(), strlen($src) + 1))] = $file->getPathname();
            }
        }

        ksort($files);

        foreach ($files as $relative => $path) {
            yield $relative => (string) file_get_contents($path);
        }
    }

    /** @return list<array{id: int|null, text: string, line: int}> 空白とコメントを除いた token */
    private static function tokens(string $code): array
    {
        $tokens = [];
        $line = 1;

        foreach (token_get_all($code) as $token) {
            [$id, $text] = is_array($token) ? [$token[0], $token[1]] : [null, $token];
            $line = is_array($token) ? $token[2] : $line;

            if (! in_array($id, [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                $tokens[] = ['id' => $id, 'text' => $text, 'line' => $line];
            }
        }

        return $tokens;
    }

    /** $i の開きかっこに対応する閉じかっこの位置 */
    private static function closing(array $tokens, int $i): int
    {
        $open = $tokens[$i]['text'];
        $close = $open === '(' ? ')' : '}';
        $depth = 0;

        for ($j = $i, $n = count($tokens); $j < $n; $j++) {
            $text = $tokens[$j]['text'];

            if ($text === $open || ($open === '{' && in_array($tokens[$j]['id'], [T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES], true))) {
                $depth++;
            } elseif ($text === $close && --$depth === 0) {
                return $j;
            }
        }

        return count($tokens) - 1;
    }

    /** @return list<array{name: string, public: bool, returns: string, start: int, end: int}> 名前のある関数 */
    private static function functions(array $tokens): array
    {
        $functions = [];

        foreach ($tokens as $i => $token) {
            if ($token['id'] !== T_FUNCTION || ($tokens[$i + 1]['id'] ?? null) !== T_STRING) {
                continue;
            }

            $public = false;

            for ($j = $i - 1; $j >= 0 && in_array($tokens[$j]['id'], [T_PUBLIC, T_PROTECTED, T_PRIVATE, T_STATIC, T_FINAL, T_ABSTRACT], true); $j--) {
                if ($tokens[$j]['id'] === T_STATIC) {
                    $public = false;

                    break;
                }

                $public = $public || $tokens[$j]['id'] === T_PUBLIC;
            }

            $end = self::closing($tokens, $i + 2);
            $returns = ($tokens[$end + 1]['text'] ?? '') === ':' ? ($tokens[$end + 2]['text'] ?? '') : '';

            for ($j = $end; isset($tokens[$j]) && ! in_array($tokens[$j]['text'], ['{', ';'], true); $j++);

            if (($tokens[$j]['text'] ?? '') === '{') {
                $functions[] = ['name' => $tokens[$i + 1]['text'], 'public' => $public, 'returns' => $returns, 'start' => $i, 'end' => self::closing($tokens, $j)];
            }
        }

        return $functions;
    }

    private static function enclosing(array $functions, int $i): ?array
    {
        $found = null;

        foreach ($functions as $function) {
            if ($function['start'] < $i && $i < $function['end'] && ($found === null || $function['start'] > $found['start'])) {
                $found = $function;
            }
        }

        return $found;
    }

    /** 直前の ::make('名前') のうち、Action の名前 */
    private static function actionName(array $tokens, int $from, int $to): ?string
    {
        for ($i = $to; $i > $from + 3; $i--) {
            if ($tokens[$i]['id'] === T_CONSTANT_ENCAPSED_STRING && $tokens[$i - 1]['text'] === '(' && $tokens[$i - 2]['text'] === 'make'
                && str_ends_with($tokens[$i - 4]['text'], 'Action')) {
                return trim($tokens[$i]['text'], '\'"');
            }
        }

        return null;
    }

    private static function add(array &$found, string $key, int $line): void
    {
        for ($n = 2, $unique = $key; isset($found[$unique]); $n++) {
            $unique = $key.'#'.$n;
        }

        $found[$unique] = $line;
    }

    /** @return list<array{int, int}> $starts の後の最初の { } */
    private static function blocks(array $tokens, Closure $starts): array
    {
        $spans = [];

        foreach ($tokens as $i => $token) {
            if (! $starts($i)) {
                continue;
            }

            $j = $i + 1;

            if (($tokens[$j]['text'] ?? '') === '(') {
                $j = self::closing($tokens, $j) + 1;
            }

            if (($tokens[$j]['text'] ?? '') === '{') {
                $spans[] = [$j, self::closing($tokens, $j)];
            }
        }

        return $spans;
    }

    /** @return list<array{int, int}> $starts の呼び出しの ( ) */
    private static function arguments(array $tokens, Closure $starts): array
    {
        $spans = [];

        foreach ($tokens as $i => $token) {
            if ($token['id'] === T_STRING && ($tokens[$i + 1]['text'] ?? '') === '(' && $starts($i)) {
                $spans[] = [$i + 1, self::closing($tokens, $i + 1)];
            }
        }

        return $spans;
    }

    private static function inside(array $spans, int $i): bool
    {
        foreach ($spans as [$from, $to]) {
            if ($from < $i && $i < $to) {
                return true;
            }
        }

        return false;
    }

    /** $i を含む文の、始まりから $i まで */
    private static function statement(array $tokens, int $i): string
    {
        $depth = 0;
        $text = '';

        for ($j = $i; $j >= 0; $j--) {
            $t = $tokens[$j]['text'];

            if ($t === ')' || $t === ']') {
                $depth++;
            } elseif ($t === '(' || $t === '[') {
                if ($depth === 0) {
                    break;
                }

                $depth--;
            } elseif ($depth === 0 && ($t === ';' || $t === '{' || $t === '}' || $t === ',' || $t === '=')) {
                break;
            }

            $text = $t.($tokens[$j]['id'] === T_RETURN ? ' ' : '').$text;
        }

        return preg_replace('/^return /', '', $text);
    }
}
