<?php

use Filament\Facades\Filament;
use Filament\Support\Facades\FilamentView;
use Illuminate\Support\Facades\Vite;

/*
 * CSP の nonce（アプリが Vite::useCspNonce() を使い、script-src から 'unsafe-inline' を外すとき）。
 * プラグインがパネルに入れるもの（render hook）の src の無い <script> には全部 nonce を付け、onclick などのインラインのイベントは出さない。
 * nonce が無いときは nonce の属性を出さない（出す HTML は今と同じ）。2026-12-01、Warp Works（from-warpworks 15 行目）。
 * プラグインの外向きのページ（共有・印刷など）は、このファイルの下で同じ cspNonceProblems() を使って確かめる。
 */

/**
 * src の無い（JSON でない）<script> で nonce="$nonce" の無いもの・on…= の属性。空なら問題なし。
 *
 * @return list<string>
 */
function cspNonceProblems(string $html, string $nonce): array
{
    $problems = [];

    preg_match_all('/<script\b[^>]*>/i', $html, $tags);

    foreach ($tags[0] as $tag) {
        if (preg_match('/\ssrc\s*=/i', $tag) || preg_match('/\stype\s*=\s*["\']?application\/(?:ld\+)?json/i', $tag)) {
            continue;
        }

        if (! str_contains($tag, ' nonce="'.$nonce.'"')) {
            $problems[] = 'nonce の無い script: '.$tag;
        }
    }

    preg_match_all('/<[a-z][^>]*\son[a-z]+\s*=[^>]*>/i', $html, $handlers);

    foreach ($handlers[0] as $tag) {
        $problems[] = 'インラインのイベント: '.$tag;
    }

    return $problems;
}

/**
 * ページ全体に入る render hook（panels::…）を全部、登録された scope ごとに描く。パネルの外（サービスプロバイダー）で登録したものと、
 * パネルごと（パネルを 1 つずつ今のパネルにして起動し、そのパネルの hook だけ）の両方。
 * 表・フォームの中の hook（tables::… など）は描くときの値が要るので、ここでは描かない（インラインの script を入れるのは panels::… だけ）。
 */
function cspRenderAllHooks(): string
{
    $view = FilamentView::getFacadeRoot();
    $read = fn (): array => (fn (): array => $this->renderHooks)->call($view);
    $write = fn (array $hooks) => (function () use ($hooks): void {
        $this->renderHooks = $hooks;
    })->call($view);

    $render = function (array $hooks): string {
        $html = '';

        foreach ($hooks as $name => $scopes) {
            if (! str_starts_with($name, 'panels::')) {
                continue;
            }

            foreach (array_keys($scopes) as $scope) {
                $html .= FilamentView::renderHook($name, $scope === '' ? null : $scope)->toHtml();
            }
        }

        return $html;
    };

    $global = $read();
    $html = $render($global);

    // filament/filament（パネル）を入れずに試すプラグインもある
    if (app()->bound('filament')) {
        foreach (Filament::getPanels() as $panel) {
            $write($global);
            Filament::setCurrentPanel($panel);
            $panel->boot();
            $html .= $render($read());
        }

        $write($global);
    }

    return $html;
}

it('adds the CSP nonce to every inline script in the render hooks and adds no inline event handlers', function (): void {
    Vite::useCspNonce('warp-csp-test');

    $html = cspRenderAllHooks();

    expect(cspNonceProblems($html, 'warp-csp-test'))->toBe([]);
    // 空振りしていないこと（このプラグインがパネルに入れるインラインの script を拾えている）
    expect($html)->toContain('<script nonce="warp-csp-test">');
});

it('adds no nonce attribute to the render hooks when the app has no CSP nonce', function (): void {
    expect(Vite::cspNonce())->toBeNull();

    $html = cspRenderAllHooks();

    expect($html)->not->toContain('nonce=');
});

it('writes no inline event handlers (onclick, onfocus …) in its PHP and Blade', function (): void {
    // 描いた HTML だけでは Action の窓の欄の属性（extraInputAttributes(['onfocus' => …])）が見えないので、元のファイルでも見る（2026-12-01、Capacity）
    $events = 'click|dblclick|focus|blur|change|input|submit|reset|load|error|select|scroll|wheel|resize|contextmenu|copy|cut|paste|drop|drag\w*|key\w+|mouse\w+|pointer\w+|touch\w+|animation\w+|transition\w+|beforeunload|unload';
    $found = [];
    $root = dirname(__DIR__, 2);

    foreach (['src', 'resources/views'] as $folder) {
        if (! is_dir("{$root}/{$folder}")) {
            continue;
        }

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator("{$root}/{$folder}", FilesystemIterator::SKIP_DOTS)) as $file) {
            if (! str_ends_with($file->getFilename(), '.php')) {
                continue;
            }

            foreach (file($file->getPathname()) as $number => $line) {
                if (preg_match("/['\"]on(?:{$events})['\"]\\s*=>|\\son(?:{$events})\\s*=\\s*[\"']/i", $line) === 1) {
                    $found[] = substr($file->getPathname(), strlen($root) + 1).':'.($number + 1).': '.trim($line);
                }
            }
        }
    }

    expect($found)->toBe([]);
});
