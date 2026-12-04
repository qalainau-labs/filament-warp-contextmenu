<?php

namespace Qalainau\FilamentWarpContextMenu;

use Filament\Actions\Contracts\HasActions;
use Filament\Support\Facades\FilamentAsset;
use Filament\Support\Facades\FilamentView;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\View\TablesRenderHook;
use Livewire\Component;
use Livewire\EventBus;
use Livewire\Livewire;
use Qalainau\FilamentWarpContextMenu\Assets\ContextMenuAlpineComponent;
use Qalainau\FilamentWarpContextMenu\Assets\ContextMenuCss;
use Qalainau\FilamentWarpContextMenu\Diagnostics\WarpDoctor;
use Qalainau\FilamentWarpContextMenu\Shortcuts\ShortcutHelp;
use Qalainau\FilamentWarpContextMenu\Support\Macros;
use Qalainau\FilamentWarpContextMenu\Support\Menus;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class WarpContextMenuServiceProvider extends PackageServiceProvider
{
    public static string $name = 'filament-warp-contextmenu';

    public static string $assetPackage = 'qalainau/filament-warp-contextmenu';

    public function configurePackage(Package $package): void
    {
        $package->name(static::$name)->hasViews('warp-contextmenu');
    }

    public function packageRegistered(): void
    {
        parent::packageRegistered();
        ShortcutHelp::registerMacro();
    }

    public function packageBooted(): void
    {
        WarpDoctor::register($this->app, 'qalainau/filament-warp-contextmenu', dirname(__DIR__));
        ShortcutHelp::register($this->app, 'warp-contextmenu::shortcuts', '[data-warp-context-menu-config], [data-warp-context-menu-entry], [data-warp-context-menu-field], [data-warp-context-menu-repeater]', [
            'open' => 'MenuKey / Shift+F10',
            'move' => 'Up / Down',
            'submenu' => 'Right / Left',
            'run' => 'Enter / Space',
            'close' => 'Esc',
        ]);

        $this->loadTranslationsFrom(__DIR__.'/../resources/lang', 'warp-contextmenu');
        if ($this->app->runningInConsole()) {
            $this->publishes([__DIR__.'/../resources/lang' => $this->app->langPath('vendor/warp-contextmenu')], 'filament-warp-contextmenu-translations');
        }
        Macros::register();
        Support\EarlyAlpineComponents::register(['warpContextMenu']);
        FilamentAsset::register([
            ContextMenuCss::make('warp-contextmenu', __DIR__.'/../resources/dist/warp-contextmenu.css')->loadedOnRequest(),
            ContextMenuAlpineComponent::make('warp-contextmenu', __DIR__.'/../resources/dist/components/contextmenu.js')->loadedOnRequest(),
        ], static::$assetPackage);
        FilamentView::registerRenderHook(TablesRenderHook::CONTENT_BEFORE, function (array $data) {
            $table = $data['table'];
            if (! Menus::enabled($table)) {
                return '';
            }
            Menus::prepare($table);

            return view()->file(__DIR__.'/../resources/views/marker.blade.php', ['config' => Menus::clientConfig('record', $table)]);
        });
        // Filament resolves mountedActions during bootedInteractsWithTable(), before
        // a call hook. Preserve the snapshot, register menu actions after boot, and
        // ask Filament itself to resolve it again (including its record query).
        app(EventBus::class)->before('hydrate', function (Component $component): void {
            if ($component instanceof HasActions) {
                Macros::set($component, 'mounted', $component->mountedActions ?? []);
            }
        });
        app(EventBus::class)->after('hydrate', function (Component $component): void {
            // A lazy component's first request (Livewire's lazy load) skips boot and
            // booted, so Filament has not built the table or its actions yet.
            if (! $component instanceof HasActions || \Livewire\store($component)->has('skipHydrate')) {
                return;
            }
            if ($component instanceof HasTable && Menus::enabled($component->getTable())) {
                Menus::prepare($component->getTable());
            }
            Menus::pageActions($component);
            $mounted = Macros::get($component, 'mounted', []);
            if ($mounted !== [] && ($component->mountedActions ?? []) === []) {
                Menus::whileResolvable($component, fn () => (function (array $mounted): void {
                    if (method_exists($this, 'cacheMountedActions') && property_exists($this, 'mountedActions') && $this->cacheMountedActions($mounted) !== []) {
                        $this->mountedActions = $mounted;
                    }
                })->call($component, $mounted));
            }
        });
        Livewire::listen('update', function (Component $component): void {
            Macros::set($component, 'nativeCall', true);
        });
        Livewire::listen('call', function (Component $component, $method, $params, $context, $returnEarly): ?\Closure {
            if ($method !== '__warpContextMenu') {
                Macros::set($component, 'nativeCall', true);
                if (Macros::get($component, 'skippedMenuRender', false)) {
                    \Livewire\store($component)->unset('skipRender');
                    Macros::set($component, 'skippedMenuRender', false);
                }
            }
            if ($method === '__warpContextMenuRevert') {
                Support\Surfaces::revert($component, $params[0] ?? null);
                $returnEarly(null);

                return null;
            }
            if ($method === '__warpContextMenuFilter') {
                Support\FilterByValue::apply($component, $params);
                $returnEarly(null);

                return null;
            }
            if ($method === '__warpContextMenu') {
                if (! Macros::get($component, 'nativeCall', false)) {
                    $component->skipRender();
                    Macros::set($component, 'skippedMenuRender', true);
                }
                $keys = is_array($params[0] ?? null) ? $params[0] : [];
                $kind = array_key_exists(1, $params) ? $params[1] : 'record';
                $kind = is_string($kind) ? $kind : '';
                // Livewire bundles hover prefetches with other menu requests. Keep
                // duplicate protection per component/surface, allowing entry keys.
                $requestKey = serialize([$component->getId(), $kind, in_array($kind, ['entry', 'field', 'repeater'], true) ? $keys : null]);
                $fetched = request()->attributes->get('warpContextMenuFetched', []);
                if (isset($fetched[$requestKey])) {
                    $returnEarly([]);

                    return null;
                }
                $fetched[$requestKey] = true;
                request()->attributes->set('warpContextMenuFetched', $fetched);
                $returnEarly(Menus::fetch($component, $keys, $kind));

                return null;
            }
            // A new request reconstructs the table before Filament resolves mounted actions.
            if (in_array($method, ['mountAction', 'callMountedAction'], true) && $component instanceof HasActions) {
                if ($component instanceof HasTable && Menus::enabled($component->getTable())) {
                    Menus::prepare($component->getTable());
                }
                Menus::pageActions($component);
                // Filament resolves the action inside the call; put the record actions back afterwards.
                $restore = Menus::makeResolvable($component);

                return static function () use ($restore): void {
                    $restore();
                };
            }

            return null;
        });
    }
}
