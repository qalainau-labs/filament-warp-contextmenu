<?php

namespace Qalainau\FilamentWarpContextMenu\Tests\Fixtures;

use Filament\Actions\Action;
use Filament\Forms\Components\Builder;
use Filament\Forms\Components\Builder\Block;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\TextInput;
use Filament\Pages\Page;
use Filament\Schemas\Schema;

class RepeaterPage extends Page
{
    protected string $view = 'warp-contextmenu::test-field-page';

    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        $fields = [];
        foreach (['lines', 'blocks'] as $kind) {
            foreach (['normal', 'plain', 'off', 'min', 'max', 'disabled', 'hidden', 'collapse', 'custom'] as $variant) {
                $name = $kind.'_'.$variant;
                $field = $kind === 'lines'
                    ? Repeater::make($name)->schema([TextInput::make('product')])->itemLabel(fn (array $state): ?string => $state['product'] ?? null)
                    : Builder::make($name)->blocks([Block::make('heading')->schema([TextInput::make('product')])]);
                $rows = [['product' => 'Alpha'], ['product' => 'Beta']];
                $field->default($kind === 'lines' ? $rows : array_map(fn ($data) => ['type' => 'heading', 'data' => $data], $rows))->cloneable();
                if ($variant !== 'plain') {
                    $field->contextMenu($variant === 'custom' ? fn () => [
                        Action::make('inspect')->label(fn (array $arguments): string => 'Inspect '.$arguments['item'])->action(fn () => null),
                        Action::make('forbidden')->authorize(false),
                    ] : []);
                }
                if ($variant === 'custom') {
                    $field->deleteAction(fn (Action $action) => $action->requiresConfirmation());
                }
                match ($variant) {
                    'off' => $field->cloneable(false)->reorderable(false)->deletable(false),
                    'min' => $field->minItems(2),
                    'max' => $field->maxItems(2),
                    'disabled' => $field->disabled(),
                    'hidden' => $field->hidden(),
                    'collapse' => $field->collapsible(),
                    default => null,
                };
                $fields[] = $field;
            }
        }

        return $schema->statePath('data')->components($fields);
    }
}
