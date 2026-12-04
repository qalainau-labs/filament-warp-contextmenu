<?php

use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Qalainau\FilamentWarpContextMenu\Support\FilterByValue;
use Qalainau\FilamentWarpContextMenu\Support\Menus;
use Qalainau\FilamentWarpContextMenu\Tests\Fixtures\Customer;
use Qalainau\FilamentWarpContextMenu\Tests\Fixtures\MenuTable;

use function Pest\Livewire\livewire;

enum CellFilterState: string
{
    case Alice = 'Alice';
}

enum CellFilterUnit
{
    case Alice;
}

beforeEach(function () {
    usePanel('admin');
    $this->actingAs(manager());
    $this->alice = Customer::create(['name' => 'Alice', 'secret' => true]);
    $this->bob = Customer::create(['name' => 'Bob', 'secret' => false]);
    MenuTable::$configure = null;
});

afterEach(fn () => MenuTable::$configure = null);

function cellFilterTable(bool $multiple = false, bool $defer = true): void
{
    MenuTable::$configure = fn ($table) => $table->filters([
        SelectFilter::make('name')->label('Customer name')->multiple($multiple)->options(['Alice' => 'Alice label', 'Bob' => 'Bob label']),
    ])->deferFilters($defer)->contextMenuFilterByValue();
}

function cellFilterItems($test, Customer $record, string $column = 'name'): array
{
    return Menus::fetch($test->instance(), [$record->id])[$record->id]['filters'][$column] ?? [];
}

it('leaves the default payload unchanged', function () {
    $test = livewire(MenuTable::class);
    expect(Menus::fetch($test->instance(), [$this->alice->id])[$this->alice->id])->not->toHaveKey('filters');
});

it('automatically matches columns and uses option labels and filter details', function () {
    cellFilterTable();
    $items = cellFilterItems(livewire(MenuTable::class), $this->alice);
    expect($items)->toHaveCount(1)
        ->and($items[0])->toMatchArray(['name' => 'filter_by_value', 'label' => 'Show only “Alice label”', 'detail' => 'Customer name', 'mode' => 'only', 'checked' => false, 'checkable' => true]);
});

it('enables menus with explicit mappings and injects a typed record', function () {
    MenuTable::$configure = fn ($table) => Table::make($table->getLivewire())->query(Customer::query())
        ->columns([TextColumn::make('name')->contextMenuFilter('state', fn (Customer $person) => CellFilterState::from($person->name))])
        ->filters([SelectFilter::make('state')->attribute('name')->options(['Alice' => 'Paid'])]);
    // Use only Alice: Bob intentionally has no enum case.
    $test = livewire(MenuTable::class);
    expect(Menus::enabled($test->instance()->getTable()))->toBeTrue()
        ->and(cellFilterItems($test, $this->alice)[0]['label'])->toBe('Show only “Paid”');
    $test->call('__warpContextMenuFilter', $this->alice->id, 'name', 'only')->assertSet('tableFilters.state.value', 'Alice')
        ->assertCanSeeTableRecords([$this->alice])->assertCanNotSeeTableRecords([$this->bob]);
});

it('skips empty and array values and supports opting a column out', function () {
    MenuTable::$configure = fn ($table) => $table->columns([
        TextColumn::make('name')->contextMenuFilter(false),
        TextColumn::make('null')->contextMenuFilter('name', fn ($record) => null),
        TextColumn::make('empty')->contextMenuFilter('name', fn ($record) => ''),
        TextColumn::make('tags')->contextMenuFilter('name', fn ($record) => ['Alice']),
    ])->filters([SelectFilter::make('name')])->contextMenuFilterByValue();
    $test = livewire(MenuTable::class);
    expect(FilterByValue::items($test->instance()->getTable(), $this->alice))->toBe([]);
});

it('rejects invalid explicit mappings', function () {
    $test = livewire(MenuTable::class);
    $test->instance()->getTable()->columns([TextColumn::make('name')->contextMenuFilter('missing')]);
    expect(fn () => FilterByValue::columns($test->instance()->getTable()))->toThrow(LogicException::class,
        'Warp Context Menu: column [name] maps to filter [missing], which is not a SelectFilter or TernaryFilter on this table.');
    $test->instance()->getTable()->filters([Filter::make('missing')]);
    expect(fn () => FilterByValue::columns($test->instance()->getTable()))->toThrow(LogicException::class);
});

it('skips automatic mismatches and hidden filters and columns', function () {
    MenuTable::$configure = fn ($table) => $table->columns([
        TextColumn::make('name')->hidden(),
        TextColumn::make('secret')->toggleable(isToggledHiddenByDefault: true),
        TextColumn::make('missing'),
        TextColumn::make('hiddenFilter')->contextMenuFilter('hidden'),
        TextColumn::make('ordinary'),
    ])->filters([SelectFilter::make('name'), SelectFilter::make('secret'), SelectFilter::make('hidden')->hidden(), Filter::make('ordinary')])
        ->contextMenuFilterByValue();
    expect(FilterByValue::columns(livewire(MenuTable::class)->instance()->getTable()))->toBe([]);
});

it('applies single filters immediately and clears checked filters with native reset', function (bool $defer) {
    cellFilterTable(defer: $defer);
    $test = livewire(MenuTable::class)->set('paginators.page', 2)
        ->call('__warpContextMenuFilter', $this->alice->id, 'name', 'only')
        ->assertSet('tableFilters.name.value', 'Alice')->assertSet('paginators.page', 1)
        ->assertCanSeeTableRecords([$this->alice])->assertCanNotSeeTableRecords([$this->bob]);
    expect(cellFilterItems($test, $this->alice)[0])->toMatchArray(['checked' => true, 'mode' => 'clear']);
    $test->call('__warpContextMenuFilter', $this->alice->id, 'name', 'clear')->assertSet('tableFilters.name.value', null)
        ->assertCanSeeTableRecords([$this->alice, $this->bob]);
})->with([true, false]);

it('excludes from all options or the current multiple selection', function (bool $defer) {
    cellFilterTable(multiple: true, defer: $defer);
    $test = livewire(MenuTable::class);
    expect(cellFilterItems($test, $this->alice))->toHaveCount(2);
    $test->call('__warpContextMenuFilter', $this->alice->id, 'name', 'exclude')->assertSet('tableFilters.name.values', ['Bob'])
        ->assertCanSeeTableRecords([$this->bob])->assertCanNotSeeTableRecords([$this->alice]);
    $test->call('removeTableFilter', 'name')->filterTable('name', ['Alice', 'Bob']);
    $test->call('__warpContextMenuFilter', $this->bob->id, 'name', 'exclude')->assertSet('tableFilters.name.values', ['Alice']);
    expect(cellFilterItems($test, $this->alice))->toHaveCount(1)
        ->and(cellFilterItems($test, $this->alice)[0]['checked'])->toBeTrue();
    $test->call('__warpContextMenuFilter', $this->alice->id, 'name', 'exclude')->assertSet('tableFilters.name.values', ['Alice']);
    $test->call('__warpContextMenuFilter', $this->alice->id, 'name', 'clear')->assertSet('tableFilters.name.values', []);
})->with([true, false]);

it('sets only one value in a multiple filter and handles repeated calls', function () {
    cellFilterTable(multiple: true);
    $test = livewire(MenuTable::class)->call('__warpContextMenuFilter', $this->alice->id, 'name', 'only')
        ->call('__warpContextMenuFilter', $this->alice->id, 'name', 'only')->assertSet('tableFilters.name.values', ['Alice']);
    expect(cellFilterItems($test, $this->alice)[0]['checked'])->toBeTrue();
    $test->call('__warpContextMenuFilter', $this->alice->id, 'name', 'clear')
        ->call('__warpContextMenuFilter', $this->alice->id, 'name', 'clear')->assertSet('tableFilters.name.values', []);
});

it('does not offer exclusion without known options or for unknown values', function () {
    MenuTable::$configure = fn ($table) => $table->filters([SelectFilter::make('name')->multiple()->options(['Bob' => 'Bob'])])->contextMenuFilterByValue();
    $test = livewire(MenuTable::class);
    expect(cellFilterItems($test, $this->alice))->toHaveCount(1);
    $test->call('__warpContextMenuFilter', $this->alice->id, 'name', 'exclude')->assertSet('tableFilters.name.values', []);
});

it('does not accept keys outside the table query or client supplied values', function () {
    MenuTable::$configure = fn ($table) => $table->query(Customer::query()->where('name', 'Alice'))
        ->filters([SelectFilter::make('name')->options(['Alice' => 'Alice', 'Bob' => 'Bob'])])->contextMenuFilterByValue();
    $test = livewire(MenuTable::class)->call('__warpContextMenuFilter', $this->bob->id, 'name', 'only')->assertSet('tableFilters.name.value', null)
        ->call('__warpContextMenuFilter', [$this->alice->id], 'name', 'only')->assertSet('tableFilters.name.value', null)
        ->call('__warpContextMenuFilter', $this->alice->id, ['name'], 'only')->assertSet('tableFilters.name.value', null)
        ->call('__warpContextMenuFilter', $this->alice->id, 'unknown', 'only')->assertSet('tableFilters.name.value', null)
        ->call('__warpContextMenuFilter', $this->alice->id, 'name', 'bad')->assertSet('tableFilters.name.value', null)
        ->call('__warpContextMenuFilter', $this->alice->id, 'name', 'only', 'Bob')->assertSet('tableFilters.name.value', null);
});

it('normalizes ternary true and false to Filament states', function (bool $defer) {
    MenuTable::$configure = fn ($table) => $table->columns([TextColumn::make('secret')])->filters([TernaryFilter::make('secret')->trueLabel('Yes')->falseLabel('No')])
        ->deferFilters($defer)->contextMenuFilterByValue();
    $test = livewire(MenuTable::class);
    expect(cellFilterItems($test, $this->bob, 'secret')[0]['label'])->toBe('Show only “No”');
    $test->call('__warpContextMenuFilter', $this->bob->id, 'secret', 'only')->assertSet('tableFilters.secret.value', '0')
        ->assertCanSeeTableRecords([$this->bob])->assertCanNotSeeTableRecords([$this->alice]);
    expect(cellFilterItems($test, $this->bob, 'secret')[0]['checked'])->toBeTrue();
    $test->call('__warpContextMenuFilter', $this->bob->id, 'secret', 'clear')
        ->call('__warpContextMenuFilter', $this->alice->id, 'secret', 'only')->assertSet('tableFilters.secret.value', '1')
        ->assertCanSeeTableRecords([$this->alice])->assertCanNotSeeTableRecords([$this->bob]);
})->with([true, false]);

it('uses formatted labels literally and truncates to forty characters', function () {
    MenuTable::$configure = fn ($table) => $table->columns([TextColumn::make('name')->formatStateUsing(fn () => '<b>'.str_repeat('あ', 45).'</b>')])
        ->filters([SelectFilter::make('name')])->contextMenuFilterByValue();
    $test = livewire(MenuTable::class);
    $originalRecord = $test->instance()->getTable()->getColumn('name')->getRecord();
    expect(cellFilterItems($test, $this->alice)[0]['label'])->toBe('Show only “<b>'.str_repeat('あ', 37).'…”')
        ->and($test->instance()->getTable()->getColumn('name')->getRecord())->toBe($originalRecord);
});

it('normalizes unit enums and models and resolves each row independently', function () {
    MenuTable::$configure = fn ($table) => $table->columns([
        TextColumn::make('name')->contextMenuFilter('name', fn ($record) => $record->name === 'Alice' ? CellFilterUnit::Alice : $record->name),
        TextColumn::make('id')->contextMenuFilter('id', fn (Customer $record) => $record),
    ])->filters([SelectFilter::make('name'), SelectFilter::make('id')]);
    $test = livewire(MenuTable::class);
    $payload = Menus::fetch($test->instance(), [$this->alice->id, $this->bob->id]);
    expect($payload[$this->alice->id]['filters']['name'][0]['label'])->toBe('Show only “Alice”')
        ->and($payload[$this->bob->id]['filters']['name'][0]['label'])->toBe('Show only “Bob”');
    $test->call('__warpContextMenuFilter', $this->bob->id, 'id', 'only')->assertSet('tableFilters.id.value', (string) $this->bob->id);
});

it('renders after bundled menu retrieval and repeated filter calls in one request', function () {
    cellFilterTable();
    $test = livewire(MenuTable::class)->update([
        ['method' => '__warpContextMenu', 'params' => [[$this->alice->id], 'record']],
        ['method' => '__warpContextMenuFilter', 'params' => [$this->alice->id, 'name', 'only']],
        ['method' => '__warpContextMenuFilter', 'params' => [$this->alice->id, 'name', 'only']],
    ])->assertSet('tableFilters.name.value', 'Alice')->assertCanSeeTableRecords([$this->alice])->assertCanNotSeeTableRecords([$this->bob]);
    expect($test->effects)->toHaveKey('html');
    expect(array_slice($test->effects['returns'], 1))->toBe([null, null]);
});

it('recomputes values from the record after menu retrieval', function () {
    cellFilterTable();
    $test = livewire(MenuTable::class)->call('__warpContextMenu', [$this->alice->id]);
    $this->alice->update(['name' => 'Bob']);
    $test->call('__warpContextMenuFilter', $this->alice->id, 'name', 'only')->assertSet('tableFilters.name.value', 'Bob');
});

it('uses Filament session persistence and deselects records', function () {
    MenuTable::$configure = fn ($table) => $table->filters([SelectFilter::make('name')->options(['Alice' => 'Alice', 'Bob' => 'Bob'])])
        ->persistFiltersInSession()->selectable()->contextMenuFilterByValue();
    $test = livewire(MenuTable::class)->set('selectedTableRecords', [(string) $this->alice->id])
        ->call('__warpContextMenuFilter', $this->bob->id, 'name', 'only')->assertDispatched('deselectAllTableRecords');
    expect(session()->get($test->instance()->getTableFiltersSessionKey()))->toBe(['name' => ['value' => 'Bob']]);
});
