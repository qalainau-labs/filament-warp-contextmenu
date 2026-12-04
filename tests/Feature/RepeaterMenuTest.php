<?php

use Filament\Facades\Filament;
use Qalainau\FilamentWarpContextMenu\Support\RepeaterMenus;
use Qalainau\FilamentWarpContextMenu\Tests\Fixtures\RepeaterPage;

use function Pest\Livewire\livewire;

beforeEach(function () {
    usePanel('admin');
    $this->actingAs(manager());
    view()->addNamespace('warp-contextmenu', __DIR__.'/../views');
});

it('opts in item wrappers instead of the inherited field menu', function () {
    $page = livewire(RepeaterPage::class);
    foreach (['lines', 'blocks'] as $kind) {
        $page->assertSeeHtml('data-warp-context-menu-repeater="form.'.$kind.'_normal"')
            ->assertDontSeeHtml('data-warp-context-menu-field="form.'.$kind.'_normal"')
            ->assertDontSeeHtml('data-warp-context-menu-repeater="form.'.$kind.'_plain"');
        expect($page->instance()->getSchemaComponent('form.'.$kind.'_plain')->getExtraAttributes())->toBe([]);
    }
});

it('serializes native item actions with their arguments labels and schema context', function (string $kind) {
    $page = livewire(RepeaterPage::class);
    $key = 'form.'.$kind.'_normal';
    $item = array_key_first($page->get('data')[$kind.'_normal']);
    $payload = RepeaterMenus::fetch($page->instance(), $key, $item);
    $actions = array_values(array_filter($payload['items'], fn ($item) => $item['type'] === 'item'));
    expect(array_column($actions, 'name'))->toBe(['clone', 'moveUp', 'moveDown', 'reorder', 'reorder', 'delete']);
    foreach ($actions as $action) {
        expect($action['label'])->toBeString()->not->toBe('');
        expect($action['context'])->toBe(['schemaComponent' => $key]);
        expect($action['arguments'])->toBe(['item' => $item]);
    }
    expect(array_column($actions, 'operation'))->toBe(['move_to_top', 'move_to_bottom']);
    expect($payload['heading'])->toBe($kind === 'lines' ? 'Alpha' : null);
    $page->call('__warpContextMenu', [$key, $item], 'repeater')->assertReturned($payload);
    $page->call('__warpContextMenu', [$key], 'field')->assertReturned([]);
})->with(['lines', 'blocks']);

it('respects limits visibility disabled and item existence', function (string $kind) {
    $page = livewire(RepeaterPage::class);
    foreach (['off' => [], 'min' => ['clone', 'moveUp', 'moveDown', 'reorder', 'reorder'], 'max' => ['moveUp', 'moveDown', 'reorder', 'reorder', 'delete'], 'collapse' => ['clone', 'moveUp', 'moveDown', 'reorder', 'reorder', 'collapse', 'expand', 'delete']] as $variant => $names) {
        $item = array_key_first($page->get('data')[$kind.'_'.$variant]);
        $payload = RepeaterMenus::fetch($page->instance(), 'form.'.$kind.'_'.$variant, $item);
        expect(array_values(array_filter(array_column($payload['items'], 'name'))))->toBe($names);
    }
    foreach (['disabled', 'hidden', 'plain'] as $variant) {
        $item = array_key_first($page->get('data')[$kind.'_'.$variant]);
        expect(RepeaterMenus::fetch($page->instance(), 'form.'.$kind.'_'.$variant, $item))->toBe([]);
    }
    foreach (['missing', null, []] as $item) {
        expect(RepeaterMenus::fetch($page->instance(), 'form.'.$kind.'_normal', $item))->toBe([]);
    }
    $item = array_key_first($page->get('data')[$kind.'_custom']);
    $payload = RepeaterMenus::fetch($page->instance(), 'form.'.$kind.'_custom', $item);
    expect($payload['items'][0])->toMatchArray(['name' => 'inspect', 'label' => 'Inspect '.$item, 'arguments' => ['item' => $item]]);
    expect(array_column($payload['items'], 'name'))->not->toContain('forbidden');
    $page->call('mountAction', 'inspect', ['item' => $item], ['schemaComponent' => 'form.'.$kind.'_custom'])->assertHasNoErrors();
})->with(['lines', 'blocks']);

it('mounts the payload actions through Filament to clone move reorder and delete', function (string $kind) {
    $page = livewire(RepeaterPage::class);
    $path = 'data.'.$kind.'_normal';
    $key = 'form.'.$kind.'_normal';
    $keys = array_keys($page->get($path));
    $invoke = function (string $name, string $item, ?array $order = null) use ($page, $key): void {
        $payload = RepeaterMenus::fetch($page->instance(), $key, $item);
        $action = collect($payload['items'])->firstWhere('name', $name);
        expect($action)->not->toBeNull();
        $page->call('mountAction', $action['name'], $order === null ? $action['arguments'] : ['items' => $order], $action['context'])->assertHasNoErrors();
    };
    $invoke('moveUp', $keys[1]);
    expect(array_keys($page->get($path)))->toBe(array_reverse($keys));
    $invoke('reorder', $keys[0], $keys);
    expect(array_keys($page->get($path)))->toBe($keys);
    $invoke('reorder', $keys[0], array_reverse($keys));
    expect(array_keys($page->get($path)))->toBe(array_reverse($keys));
    $invoke('clone', $keys[0]);
    expect($page->get($path))->toHaveCount(3);
    $invoke('delete', $keys[0]);
    expect($page->get($path))->toHaveCount(2)->not->toHaveKey($keys[0]);
})->with(['lines', 'blocks']);

it('renders the item menu marker when page menus are disabled', function () {
    Filament::getCurrentPanel()->getPlugin('warp-contextmenu')->pages(false);
    Filament::getCurrentPanel()->boot();
    request()->attributes->remove('warpContextMenuFields');
    livewire(RepeaterPage::class)->assertSeeHtml('data-warp-context-menu-kind="page"');
    expect(request()->attributes->get('warpContextMenuFields'))->toBeTrue();
});

it('honors native per item visibility labels authorization and reordering settings', function (string $kind) {
    $page = livewire(RepeaterPage::class);
    $key = 'form.'.$kind.'_normal';
    $field = $page->instance()->getSchemaComponent($key);
    $keys = array_keys($page->get('data')[$kind.'_normal']);
    $field->getAction('clone')->label(fn (array $arguments): string => 'Copy '.$arguments['item'])
        ->visible(fn (array $arguments): bool => $arguments['item'] === $keys[0]);
    $payload = RepeaterMenus::fetch($page->instance(), $key, $keys[0]);
    expect($payload['items'][0]['label'])->toBe('Copy '.$keys[0]);
    expect(array_column(RepeaterMenus::fetch($page->instance(), $key, $keys[1])['items'], 'name'))->not->toContain('clone');
    $field->getAction('delete')->authorize(false);
    $field->reorderableWithDragAndDrop(false);
    $names = array_column(RepeaterMenus::fetch($page->instance(), $key, $keys[0])['items'], 'name');
    expect($names)->toContain('moveUp', 'moveDown')->not->toContain('delete', 'reorder');
    $field->getAction('moveUp')->hidden();
    expect(array_column(RepeaterMenus::fetch($page->instance(), $key, $keys[0])['items'], 'name'))->not->toContain('moveUp');
})->with(['lines', 'blocks']);

it('preserves native deletion confirmation', function (string $kind) {
    $page = livewire(RepeaterPage::class);
    $key = 'form.'.$kind.'_custom';
    $path = 'data.'.$kind.'_custom';
    $item = array_key_first($page->get($path));
    $payload = RepeaterMenus::fetch($page->instance(), $key, $item);
    $action = collect($payload['items'])->firstWhere('name', 'delete');
    $page->call('mountAction', $action['name'], $action['arguments'], $action['context'])
        ->assertSet('mountedActions.0.name', 'delete');
    expect($page->get($path))->toHaveCount(2);
    $page->call('callMountedAction')->assertHasNoErrors();
    expect($page->get($path))->toHaveCount(1)->not->toHaveKey($item);
})->with(['lines', 'blocks']);

it('keeps menu-only item actions out of the item header buttons', function (string $kind) {
    // 2026-12-05：extraItemActions で登録していたので、どの項目の見出しにも中身の無いボタン（title="Inspect …"）が出ていた。
    $page = livewire(RepeaterPage::class);
    $item = array_key_first($page->get('data')[$kind.'_custom']);
    expect(collect(RepeaterMenus::fetch($page->instance(), 'form.'.$kind.'_custom', $item)['items'])->pluck('name'))->toContain('inspect');
    $page->assertDontSeeHtml('Inspect '.$item);
})->with(['lines', 'blocks']);
