<?php

// 自動生成: Warp monorepo の shared/php/Shortcuts/ShortcutHelp.php から bin/sync-shared でコピーしたもの。直すときは shared/ のほうを直す。

namespace Qalainau\FilamentWarpContextMenu\Shortcuts;

use Closure;
use Filament\Panel;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\HtmlString;
use WeakMap;

/** @internal Shared registration; only panels that opt in receive any markup. */
final class ShortcutHelp
{
    public const GROUPS = 'qalainau.warp.shortcut-groups';

    public static function registerMacro(): void
    {
        if (Panel::hasMacro('warpShortcutHelp')) {
            return;
        }

        Panel::macro('warpShortcutHelp', (new self)->macro(new WeakMap));
    }

    /**
     * マクロの本体。インスタンスのメソッドで作るのは、PHPStan が `$this`（呼ぶときに Panel に結び直される）を
     * static の文脈の未定義の変数と見ないため（ServiceProvider の中で書くマクロと同じ形）。
     *
     * @param  WeakMap<object, mixed>  $panels  パネルごとの条件（['condition' => bool|Closure]）
     */
    private function macro(WeakMap $panels): Closure
    {
        return function (bool|Closure $condition = true) use ($panels): Panel {
            /** @var Panel $this */
            if (! isset($panels[$this])) { // @phpstan-ignore varTag.nativeType (Macroable が呼ぶときに Panel に結び直す)
                $panel = $this;
                $this->renderHook(PanelsRenderHook::BODY_END, function () use ($panels, $panel): HtmlString|string {
                    if (! $panel->evaluate($panels[$panel]['condition'])) {
                        return '';
                    }

                    // warp-safe-html: fixed local JS and JSON_HEX escaped translations; nonce is escaped.
                    return new HtmlString(ShortcutHelp::html(app()));
                });
            }
            $panels[$this] = ['condition' => $condition];

            return $this;
        };
    }

    /** @param array<string, string> $keys */
    public static function register(Container $app, string $id, string $selector, array $keys): void
    {
        self::registerMacro();
        $groups = $app->bound(self::GROUPS) ? $app->make(self::GROUPS) : [];
        $groups[$id] ??= ['id' => $id, 'selector' => $selector, 'keys' => $keys];
        $app->instance(self::GROUPS, $groups);
    }

    public static function html(Container $app): string
    {
        $groups = $app->bound(self::GROUPS) ? $app->make(self::GROUPS) : [];
        if ($groups === []) {
            return '';
        }
        $namespace = explode('::', array_key_first($groups))[0];
        $data = [];
        foreach (['title', 'close', 'empty', 'page', 'hint', 'or', 'then', 'click', 'drag', 'menu_key'] as $key) {
            $data[$key] = __($namespace.'::shortcut-help.'.$key);
        }
        $data['groups'] = [];
        foreach ($groups as $group) {
            $keys = [];
            foreach ($group['keys'] as $key => $combination) {
                $keys[] = ['keys' => $combination, 'label' => __($group['id'].'.'.$key)];
            }
            $data['groups'][] = ['title' => __($group['id'].'.title'), 'selector' => $group['selector'], 'keys' => $keys];
        }
        $json = json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $nonce = Vite::cspNonce();
        $attribute = filled($nonce) ? ' nonce="'.e($nonce).'"' : '';
        $script = str_replace('</', '<\\/', (string) file_get_contents(dirname(__DIR__, 2).'/resources/js/shortcut-help.js'));

        return '<script type="application/json" id="warp-shortcut-help-data"'.$attribute.'>'.$json.'</script><script'.$attribute.'>'.$script.'</script>';
    }
}
