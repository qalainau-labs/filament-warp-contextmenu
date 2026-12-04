<?php

namespace Qalainau\FilamentWarpContextMenu\Support;

use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Toggle;
use Filament\Infolists\Components\Entry;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Livewire\Component;
use Qalainau\FilamentWarpContextMenu\Separator;

/** @internal */
final class Surfaces
{
    public static function recordTitle(Table $table, Model $record): ?string
    {
        // 5.9 installs a legacy resolver even when no title was configured. Evaluate
        // it before getRecordTitle(), which substitutes the model label for null.
        $title = (function () use ($record) {
            return $this->evaluate($this->recordTitle, ['record' => $record]);
        })->call($table);
        $title ??= filled($attribute = $table->getRecordTitleAttribute()) ? $record->getAttributeValue($attribute) : null;

        return filled($title) ? (trim($table->getRecordTitle($record)) ?: null) : null;
    }

    public static function table(Component&HasTable $component, Table $table, string $kind): array
    {
        if (! Macros::get($table, $kind === 'column' ? 'headers' : 'table', true)) {
            return [];
        }
        if ($kind === 'column') {
            $columns = [];
            foreach ($table->getVisibleColumns() as $column) {
                $columns[$column->getName()] = ['sortable' => $column->isSortable(), 'toggleable' => $column->isToggleable()];
            }

            return ['columns' => $columns, 'sortColumn' => $component->getTableSortColumn(), 'sortDirection' => $component->getTableSortDirection()];
        }

        return ['items' => Menus::serialize($table->getHeaderActions()), 'selectable' => $table->isSelectionEnabled(), 'filters' => $table->getFilters() !== []];
    }

    public static function entryActions(Entry|Field $entry): array
    {
        $actions = $entry->evaluate(Macros::get($entry, 'actions', []));
        $flat = [];
        foreach ($actions as $action) {
            if ($action instanceof Separator) {
                continue;
            }
            if ($action instanceof ActionGroup) {
                $entry->prepareActionGroup($action);
                array_push($flat, ...array_values($action->getFlatActions()));
            } elseif ($action instanceof Action) {
                $flat[] = $entry->prepareAction($action);
            }
        }
        Macros::set($entry, 'resolvedActions', $actions);

        return $flat;
    }

    public static function entry(Component $component, mixed $key, bool $enabled): array
    {
        if (! $enabled || ! is_string($key) || ! method_exists($component, 'getSchemaComponent')) {
            return [];
        }
        // Filament resolves through visible schemas only, including hidden parents.
        $entry = $component->getSchemaComponent($key);
        if (! $entry instanceof Entry || ! $entry->isVisible()) {
            return [];
        }
        $entry->getActions();

        return ['items' => Menus::serialize(Macros::get($entry, 'resolvedActions', [])), 'copyValue' => Macros::get($entry, 'copyValue', true)];
    }

    private static function fieldFor(Component $component, mixed $key): ?Field
    {
        if (! is_string($key) || ! method_exists($component, 'getSchemaComponent')) {
            return null;
        }
        // Mounted action schemas have their own lifecycle and are not field surfaces.
        if (str_starts_with($key, 'mountedAction')) {
            return null;
        }
        $field = $component->getSchemaComponent($key);

        if (! $field instanceof Field || ! $field->isVisible()) {
            return null;
        }
        $field->getActions();

        return Macros::get($field, 'fieldEnabled', false) ? $field : null;
    }

    private static function revertPath(Component $component, Field $field): ?string
    {
        if (! Macros::get($field, 'revert', true) || $field->isDisabled()
            || ! method_exists($component, 'refreshFormData') || ! method_exists($component, 'getRecord') || ! method_exists($component, 'getSchema')
            || ! $component->getRecord() || $field->getRootContainer() !== $component->getSchema('form')) {
            return null;
        }
        $formPath = $field->getRootContainer()->getStatePath();
        $path = $field->getStatePath();
        $relative = filled($formPath) && str_starts_with($path, $formPath.'.') ? substr($path, strlen($formPath) + 1) : (blank($formPath) ? $path : '');
        if ($relative === '' || str_contains($relative, '.')) {
            return null;
        }
        for ($parent = $field->getContainer()->getParentComponent(); $parent; $parent = $parent->getContainer()->getParentComponent()) {
            if ($parent instanceof Field || (method_exists($parent, 'hasRelationship') && $parent->hasRelationship())) {
                return null;
            }
        }

        return $relative;
    }

    public static function field(Component $component, mixed $key): array
    {
        $field = self::fieldFor($component, $key);
        if (! $field) {
            return [];
        }
        $payload = [
            'statePath' => $field->getStatePath(),
            'items' => Menus::serialize(Macros::get($field, 'resolvedActions', [])),
            'copyValue' => Macros::get($field, 'copyValue', true),
            'revert' => self::revertPath($component, $field) !== null,
        ];
        if (Macros::get($field, 'clear', true) && ! $field->isDisabled()
            && ! (method_exists($field, 'isReadOnly') && $field->isReadOnly())
            && ! $field instanceof Toggle && ! $field instanceof Checkbox) {
            $payload['clear'] = is_array($field->getState()) ? [] : null;
        }

        return $payload;
    }

    public static function revert(Component $component, mixed $key): void
    {
        $field = self::fieldFor($component, $key);
        if ($field && method_exists($component, 'refreshFormData') && ($path = self::revertPath($component, $field)) !== null) {
            $component->refreshFormData([$path]);
        }
    }
}
