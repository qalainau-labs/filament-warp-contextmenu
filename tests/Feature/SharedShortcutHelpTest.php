<?php

// 自動生成: Warp monorepo の shared/tests/ShortcutHelpTest.php から bin/sync-shared でコピーしたもの。直すときは shared/ のほうを直す。

use Filament\Panel;
use Filament\Support\Facades\FilamentView;
use Filament\View\PanelsRenderHook;
use Illuminate\Support\Facades\Vite;
use Qalainau\FilamentWarpContextMenu\Shortcuts\ShortcutHelp;

it('aggregates each shortcut group once and registers the panel macro', function () {
    ShortcutHelp::register(app(), 'example::shortcuts', '.example', ['save' => 'Mod+S']);
    ShortcutHelp::register(app(), 'example::shortcuts', '.other', ['other' => 'Esc']);
    expect(Panel::hasMacro('warpShortcutHelp'))->toBeTrue()
        ->and(app(ShortcutHelp::GROUPS)['example::shortcuts'])->toBe([
            'id' => 'example::shortcuts', 'selector' => '.example', 'keys' => ['save' => 'Mod+S'],
        ]);
});

it('leaves render hook bytes untouched for panels without opt in', function () {
    $before = (string) FilamentView::renderHook(PanelsRenderHook::BODY_END);
    Panel::make()->id('shortcut-help-disabled')->boot();
    $after = (string) FilamentView::renderHook(PanelsRenderHook::BODY_END);
    expect($after)->toBe($before)->not->toContain('warp-shortcut-help');
});

it('renders translated shortcut JSON once even after two macro calls', function () {
    app()->setLocale('ja');
    $panel = Panel::make()->id('shortcut-help-enabled');
    $panel->warpShortcutHelp()->warpShortcutHelp()->boot();
    $html = (string) FilamentView::renderHook(PanelsRenderHook::BODY_END);
    expect(substr_count($html, 'id="warp-shortcut-help-data"'))->toBe(1);
    preg_match('/id="warp-shortcut-help-data"[^>]*>(.*?)<\/script>/s', $html, $matches);
    $data = json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR);
    expect($data['title'])->toBe('キー操作')->and($data['groups'])->not->toBeEmpty();
    foreach ($data['groups'] as $group) {
        expect($group['title'])->not->toContain('::shortcuts.')->and($group['keys'])->not->toBeEmpty();
        foreach ($group['keys'] as $key) {
            expect($key['keys'])->toBeString()->and($key['label'])->not->toContain('::shortcuts.');
        }
    }
});

it('evaluates shortcut conditions at render time', function ($closure) {
    $enabled = false;
    $condition = $closure ? function () use (&$enabled) {
        return $enabled;
    } : false;
    Panel::make()->id('shortcut-help-condition')->warpShortcutHelp($condition)->boot();
    expect((string) FilamentView::renderHook(PanelsRenderHook::BODY_END))->not->toContain('warp-shortcut-help');
    if ($closure) {
        $enabled = true;
        expect((string) FilamentView::renderHook(PanelsRenderHook::BODY_END))->toContain('id="warp-shortcut-help-data"');
    }
})->with([false, true]);

it('escapes script closing translations and includes the response CSP nonce', function () {
    app()->setLocale('en');
    $groups = app(ShortcutHelp::GROUPS);
    $first = array_key_first($groups);
    app('translator')->addLines(['shortcuts.title' => '</script><b>unsafe</b>'], 'en', explode('::', $first)[0]);
    Vite::useCspNonce('shortcut-test-nonce');
    try {
        Panel::make()->id('shortcut-help-csp')->warpShortcutHelp()->boot();
        $html = (string) FilamentView::renderHook(PanelsRenderHook::BODY_END);
        preg_match('/id="warp-shortcut-help-data"[^>]*>(.*?)<\/script>/s', $html, $matches);
        expect($matches[1])->not->toContain('</script>')
            ->and(json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR)['groups'][0]['title'])->toBe('</script><b>unsafe</b>')
            ->and(substr_count($html, 'nonce="shortcut-test-nonce"'))->toBe(2);
    } finally {
        Vite::useCspNonce(null);
    }
});
