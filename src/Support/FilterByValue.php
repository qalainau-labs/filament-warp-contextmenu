<?php

namespace Qalainau\FilamentWarpContextMenu\Support;

use BackedEnum;
use Filament\Tables\Columns\Column;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;
use LogicException;
use UnitEnum;

/** @internal */
final class FilterByValue
{
    /** @return array<string, array{Column, SelectFilter}> */
    public static function columns(Table $table): array
    {
        $columns = [];
        foreach ($table->getColumns() as $column) {
            $explicit = Macros::get($column, 'filter');
            if ($explicit === false || ($explicit === null && ! Macros::get($table, 'filterByValue', false))) {
                continue;
            }
            $name = $explicit ?? $column->getName();
            $filter = $table->getFilter($name, withHidden: true);
            if (! $filter instanceof SelectFilter) {
                if ($explicit !== null) {
                    throw new LogicException("Warp Context Menu: column [{$column->getName()}] maps to filter [{$name}], which is not a SelectFilter or TernaryFilter on this table.");
                }

                continue;
            }
            if ($column->isHidden() || $column->isToggledHidden() || $filter->isHidden()) {
                continue;
            }
            $columns[$column->getName()] = [$column, $filter];
        }

        return $columns;
    }

    /** @return array<string, array<array<string, mixed>>> */
    public static function items(Table $table, Model|array $record): array
    {
        $items = [];
        foreach (self::columns($table) as $name => [$column, $filter]) {
            $resolved = self::resolve($table, $column, $filter, $record);
            if ($resolved === null) {
                continue;
            }
            $base = ['type' => 'item', 'detail' => (string) $filter->getLabel()];
            $items[$name] = [[...$base, 'name' => 'filter_by_value',
                'label' => __('warp-contextmenu::contextmenu.filter_by_value', ['value' => $resolved['label']]),
                'checkable' => true, 'checked' => $resolved['checked'],
                'mode' => $resolved['checked'] ? 'clear' : 'only']];
            if ($resolved['exclude'] !== []) {
                $items[$name][] = [...$base, 'name' => 'exclude_value',
                    'label' => __('warp-contextmenu::contextmenu.exclude_value', ['value' => $resolved['label']]),
                    'mode' => 'exclude'];
            }
        }

        return $items;
    }

    /** @return array{value: string, label: string, checked: bool, exclude: array<string>}|null */
    private static function resolve(Table $table, Column $column, SelectFilter $filter, Model|array $record): ?array
    {
        $original = (function () {
            return $this->record;
        })->call($column);
        try {
            $column->record($record);
            $state = $column->getState();
            $raw = Macros::get($column, 'filterValue');
            $value = self::normalize($raw === null ? $state : $column->evaluate($raw));
            if ($value === null) {
                return null;
            }
            $options = self::options($filter instanceof TernaryFilter
                ? [1 => $filter->getTrueLabel(), 0 => $filter->getFalseLabel()]
                : $filter->getOptions());
            $label = $options[$value] ?? (method_exists($column, 'formatState') ? $column->formatState($state) : $state);
            if (! is_scalar($label) && ! $label instanceof \Stringable) {
                $label = $value;
            }
            $label = trim((string) $label);
            if (mb_strlen($label) > 40) {
                $label = mb_substr($label, 0, 40).'…';
            }
            $current = $table->getLivewire()->getTableFilterState($filter->getName()) ?? [];
            $values = array_map(fn ($value) => self::normalize($value), (array) ($current['values'] ?? []));
            $checked = $filter->isMultiple() ? $values === [$value] : self::normalize($current['value'] ?? null) === $value;
            $exclude = [];
            if ($filter->isMultiple() && array_key_exists($value, $options)) {
                $exclude = array_values(array_filter($values !== [] ? $values : array_map(strval(...), array_keys($options)), fn ($key) => $key !== null && $key !== $value));
            }

            return compact('value', 'label', 'checked', 'exclude');
        } finally {
            // Column::record() cannot accept null. Reset its state cache key as the setter does.
            (function ($record): void {
                $this->record = $record;
                // 古い Filament にはこの属性が無く、書くと PHP 8.2 以降の非推奨になる
                if (array_key_exists('cachedStateCacheKey', get_object_vars($this))) {
                    $this->cachedStateCacheKey = null;
                }
            })->call($column, $original);
        }
    }

    private static function normalize(mixed $value): ?string
    {
        $value = match (true) {
            $value instanceof BackedEnum => $value->value,
            $value instanceof UnitEnum => $value->name,
            $value instanceof Model => $value->getKey(),
            is_bool($value) => $value ? '1' : '0',
            default => $value,
        };

        return (is_string($value) || is_int($value) || is_float($value)) && $value !== '' ? (string) $value : null;
    }

    /** @return array<string|int, mixed> */
    private static function options(array $options): array
    {
        $flat = [];
        foreach ($options as $key => $label) {
            if (is_array($label)) {
                $flat += self::options($label);
            } else {
                $flat[$key] = $label;
            }
        }

        return $flat;
    }

    public static function apply(Component $component, array $params): void
    {
        if (count($params) !== 3 || ! $component instanceof HasTable || ! method_exists($component, 'removeTableFilter') || ! method_exists($component, 'applyTableFilters')) {
            return;
        }
        [$key, $name, $mode] = array_values($params);
        if ((! is_string($key) && ! is_int($key)) || ! is_string($name) || ! in_array($mode, ['only', 'exclude', 'clear'], true)) {
            return;
        }
        $table = $component->getTable();
        $mapping = self::columns($table)[$name] ?? null;
        if ($mapping === null || ! ($record = $component->getTableRecord((string) $key))) {
            return;
        }
        [$column, $filter] = $mapping;
        $resolved = self::resolve($table, $column, $filter, $record);
        if ($resolved === null || ($mode === 'exclude' && $resolved['exclude'] === [])) {
            return;
        }
        if ($mode === 'clear') {
            $component->removeTableFilter($filter->getName());

            return;
        }
        $fieldName = $filter->isMultiple() ? 'values' : 'value';
        $fields = $component->getTableFiltersForm()->getComponentByStatePath($filter->getName())?->getChildSchema()->getFlatFields() ?? [];
        if (! isset($fields[$fieldName])) {
            return;
        }
        $fields[$fieldName]->state($mode === 'exclude' ? $resolved['exclude'] : ($filter->isMultiple() ? [$resolved['value']] : $resolved['value']));
        if ($table->hasDeferredFilters()) {
            $component->applyTableFilters();
        } else {
            (function (): void {
                if (method_exists($this, 'handleTableFilterUpdates')) {
                    $this->handleTableFilterUpdates();
                }
            })->call($component);
        }
    }
}
