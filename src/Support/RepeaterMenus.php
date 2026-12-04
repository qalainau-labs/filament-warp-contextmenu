<?php

namespace Qalainau\FilamentWarpContextMenu\Support;

use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Repeater;
use Livewire\Component;

/** @internal */
final class RepeaterMenus
{
    public static function configure(Repeater|Builder $field, array|Closure $actions): Repeater|Builder
    {
        // Registered like Field::contextMenu() actions, not extraItemActions: those would also render
        // as (icon-less) buttons in every item header. Resolve against the actual schema clone.
        $field->registerActions([function (Repeater|Builder $component) use ($actions): array {
            Macros::set($component, 'repeaterEnabled', true);
            $resolved = $component->evaluate($actions);
            Macros::set($component, 'repeaterActions', array_map(fn (Action $action): string => $action->getName(), $resolved));

            return $resolved;
        }]);
        $field->extraAttributes(function (Repeater|Builder $component): array {
            if (str_starts_with($component->getKey() ?? '', 'mountedAction')) {
                return [];
            }
            request()->attributes->set('warpContextMenuFields', true);

            return ['data-warp-context-menu-repeater' => $component->getKey()];
        }, merge: true);

        return $field;
    }

    public static function fetch(Component $component, mixed $key, mixed $item): array
    {
        if (! is_string($key) || ! is_string($item) || str_starts_with($key, 'mountedAction') || ! method_exists($component, 'getSchemaComponent')) {
            return [];
        }
        $field = $component->getSchemaComponent($key);
        if ((! $field instanceof Repeater && ! $field instanceof Builder) || ! $field->isVisible() || $field->isDisabled()) {
            return [];
        }
        $field->getActions();
        $state = $field->getRawState() ?? [];
        if (! Macros::get($field, 'repeaterEnabled', false) || ! array_key_exists($item, $state)) {
            return [];
        }
        $serialize = function (string $name) use ($field, $item): array {
            $action = $field->getAction($name);

            return $action ? Menus::serialize([$action(['item' => $item])]) : [];
        };
        $items = [];
        foreach (Macros::get($field, 'repeaterActions', []) as $name) {
            array_push($items, ...$serialize($name));
        }
        $separator = ['type' => 'separator'];
        $items[] = $separator;
        if ($field->isCloneable() && ($field->getMaxItems() === null || count($state) < $field->getMaxItems())) {
            array_push($items, ...$serialize($field->getCloneActionName()));
        }
        $items[] = $separator;
        if ($field->isReorderable()) {
            array_push($items, ...$serialize($field->getMoveUpActionName()), ...$serialize($field->getMoveDownActionName()));
        }
        if ($field->isReorderableWithDragAndDrop()) {
            foreach (['move_to_top', 'move_to_bottom'] as $operation) {
                foreach ($serialize($field->getReorderActionName()) as $action) {
                    $action['operation'] = $operation;
                    $action['label'] = __('warp-contextmenu::contextmenu.'.$operation);
                    $items[] = $action;
                }
            }
        }
        $items[] = $separator;
        if ($field->isCollapsible()) {
            foreach ([$field->getCollapseActionName() => 'collapse', $field->getExpandActionName() => 'expand'] as $name => $operation) {
                foreach ($serialize($name) as $action) {
                    $action['operation'] = $operation;
                    $items[] = $action;
                }
            }
        }
        $items[] = $separator;
        if ($field->isDeletable() && ($field->getMinItems() === null || count($state) > $field->getMinItems())) {
            array_push($items, ...$serialize($field->getDeleteActionName()));
        }

        $heading = $field instanceof Repeater ? $field->getItemLabel($item, array_search($item, array_keys($state), true)) : null;

        return [
            'items' => Menus::normalize($items),
            'heading' => $heading === null ? null : (string) $heading,
        ];
    }
}
