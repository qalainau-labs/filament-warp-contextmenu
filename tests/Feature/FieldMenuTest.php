<?php

use Filament\Facades\Filament;
use Filament\Forms\Components\Field;
use Qalainau\FilamentWarpContextMenu\Support\Menus;
use Qalainau\FilamentWarpContextMenu\Tests\Fixtures\Customer;
use Qalainau\FilamentWarpContextMenu\Tests\Fixtures\EditFieldPage;
use Qalainau\FilamentWarpContextMenu\Tests\Fixtures\EntryPage;
use Qalainau\FilamentWarpContextMenu\Tests\Fixtures\FieldPage;

use function Pest\Livewire\livewire;

beforeEach(function () {
    usePanel('admin');
    $this->actingAs(manager());
    view()->addNamespace('warp-contextmenu', __DIR__.'/../views');
});

it('opts in only the configured field wrappers', function () {
    $page = livewire(FieldPage::class);
    $fields = $page->instance()->getSchema('form');
    expect($fields->getComponent('plain')->getExtraFieldWrapperAttributes())->toBe([]);
    expect($fields->getComponent('name')->getExtraFieldWrapperAttributes())->toBe(['data-warp-context-menu-field' => 'form.name']);
    $page->assertSeeHtml('data-warp-context-menu-field="form.name"')->assertDontSeeHtml('data-warp-context-menu-field="form.plain"');
});

it('serializes permitted native actions and the builtins for a new form', function () {
    $page = livewire(FieldPage::class);
    $page->call('__warpContextMenu', ['form.name'], 'field')->assertReturned(function ($payload) {
        expect($payload)->toMatchArray(['statePath' => 'data.name', 'copyValue' => true, 'clear' => null, 'revert' => false]);
        expect(array_column($payload['items'][0]['items'], 'name'))->toBe(['renameField', 'fieldDialog']);
        expect($payload['items'][0]['items'][0]['context']['schemaComponent'])->toBe('form.name');

        return true;
    });
    foreach (['disabled', 'readonly', 'toggle', 'checkbox', 'off'] as $name) {
        $page->call('__warpContextMenu', ['form.'.$name], 'field')->assertReturned(function ($payload) use ($name) {
            expect($payload)->not->toHaveKey('clear');
            expect($payload['revert'])->toBeFalse();
            expect($payload['copyValue'])->toBe($name !== 'off');

            return true;
        });
    }
    $page->call('__warpContextMenu', ['form.multiple'], 'field')->assertReturned(fn ($payload) => $payload['clear'] === []);
    foreach (['form.hidden', 'form.plain', 'missing', ['form.name']] as $key) {
        $page->call('__warpContextMenu', [$key], 'field')->assertReturned([]);
    }
    $hidden = collect($page->instance()->getSchema('form')->getFlatComponents(withHidden: true))->first(fn ($field) => $field instanceof Field && $field->getName() === 'nestedHidden');
    $page->call('__warpContextMenu', [$hidden->getKey()], 'field')->assertReturned([]);
});

it('mounts schema actions and refuses unauthorized actions', function () {
    $record = Customer::create(['name' => 'Before field']);
    livewire(FieldPage::class)->call('mountAction', 'forbiddenField', [], ['schemaComponent' => 'form.name'])->assertSet('mountedActions', []);
    expect($record->fresh()->name)->toBe('Before field');
    livewire(FieldPage::class)->call('mountAction', 'renameField', [], ['schemaComponent' => 'form.name'])->assertHasNoErrors();
    expect($record->fresh()->name)->toBe('Field renamed');
});

it('reverts just the selected field through the native edit form', function () {
    $record = Customer::create(['name' => 'Saved name', 'email' => 'saved@example.com']);
    $page = livewire(EditFieldPage::class, ['record' => $record->getRouteKey()]);
    $page->call('__warpContextMenu', ['form.name'], 'field')->assertReturned(fn ($payload) => $payload['revert'] === true);
    $page->set('data.name', 'Unsaved name')->set('data.email', 'draft@example.com')
        ->call('__warpContextMenuRevert', 'form.name')->assertSet('data.name', 'Saved name')->assertSet('data.email', 'draft@example.com');
    expect($page->effects)->toHaveKey('html');
    foreach (['form.disabled', 'form.hidden', 'form.off', 'missing', ['form.name']] as $key) {
        $page->call('__warpContextMenuRevert', $key)->assertSet('data.email', 'draft@example.com');
    }
    $page->set('data.disabled', 'Draft disabled')->set('data.hidden', 'Draft hidden');
    $page->call('__warpContextMenuRevert', 'form.disabled')->assertSet('data.disabled', 'Draft disabled');
    $page->call('__warpContextMenuRevert', 'form.hidden')->assertSet('data.hidden', 'Draft hidden');
    $page->call('__warpContextMenu', ['form.readonly'], 'field')->assertReturned(fn ($payload) => $payload['revert'] === true && ! array_key_exists('clear', $payload));
    $page->set('data.rows', ['draft-row' => ['value' => 'Draft nested']]);
    $nested = collect($page->instance()->getSchema('form')->getFlatComponents())->first(fn ($field) => $field instanceof Field && $field->getName() === 'value');
    $page->assertSeeHtml('data-warp-context-menu-field="'.$nested->getKey().'"');
    $page->call('__warpContextMenu', [$nested->getKey()], 'field')->assertReturned(fn ($payload) => $payload['revert'] === false);
    $page->call('__warpContextMenuRevert', $nested->getKey())->assertSet('data.rows.draft-row.value', 'Draft nested');
});

it('excludes relationship groups from revert and action dialog fields from menus', function () {
    $record = Customer::create(['name' => 'Saved']);
    $page = livewire(EditFieldPage::class, ['record' => $record->getRouteKey()]);
    $related = collect($page->instance()->getSchema('form')->getFlatComponents())->first(fn ($field) => $field instanceof Field && $field->getStatePath() === 'data.team.name');
    expect($related)->not->toBeNull();
    $page->call('__warpContextMenu', [$related->getKey()], 'field')->assertReturned(fn ($payload) => $payload['revert'] === false);
    $page->set('data.team.name', 'Draft team')->call('__warpContextMenuRevert', $related->getKey())->assertSet('data.team.name', 'Draft team');
    $page->call('mountAction', 'fieldDialog', [], ['schemaComponent' => 'form.name'])->assertSet('mountedActions.0.name', 'fieldDialog');
    $dialog = $page->instance()->getSchemaComponent('mountedActionSchema0.dialogValue');
    expect($dialog)->toBeInstanceOf(Field::class);
    expect($dialog->getExtraFieldWrapperAttributes())->toBe([]);
    $page->assertDontSeeHtml('data-warp-context-menu-field="mountedActionSchema0.dialogValue"');
    $page->call('__warpContextMenu', ['mountedActionSchema0.dialogValue'], 'field')->assertReturned([]);
});

it('ignores revert on a create style form', function () {
    livewire(FieldPage::class)->set('data.name', 'Draft')->call('__warpContextMenuRevert', 'form.name')->assertSet('data.name', 'Draft');
});

it('renders a request scoped field marker with page menus disabled', function () {
    Filament::getCurrentPanel()->getPlugin('warp-contextmenu')->pages(false);
    Filament::getCurrentPanel()->boot();
    request()->attributes->remove('warpContextMenuFields');
    $page = livewire(FieldPage::class);
    $page->assertSeeHtml('data-warp-context-menu-kind="page"');
    expect(Menus::clientConfig('page')['pages'])->toBeFalse();
    $page->call('__warpContextMenu', ['form.name'], 'field')->assertReturned(fn ($payload) => $payload['copyValue'] === true);
    $page->call('__warpContextMenu', [], 'page')->assertReturned([]);
    request()->attributes->remove('warpContextMenuFields');
    Customer::create(['name' => 'No fields']);
    livewire(EntryPage::class)->assertDontSeeHtml('data-warp-context-menu-kind="page"');
});
