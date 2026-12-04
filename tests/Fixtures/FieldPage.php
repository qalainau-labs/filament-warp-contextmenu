<?php

namespace Qalainau\FilamentWarpContextMenu\Tests\Fixtures;

use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Pages\Page;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class FieldPage extends Page
{
    protected string $view = 'warp-contextmenu::test-field-page';

    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill(['name' => 'Original', 'email' => 'original@example.com', 'multiple' => ['a'], 'rows' => [['value' => 'Nested']]]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->model(Customer::class)->statePath('data')->components([
            TextInput::make('plain'),
            TextInput::make('name')->contextMenu(fn () => [ActionGroup::make([
                Action::make('renameField')->action(fn () => Customer::query()->update(['name' => 'Field renamed'])),
                Action::make('forbiddenField')->authorize(false),
                Action::make('hiddenField')->hidden(),
                Action::make('fieldDialog')->schema([TextInput::make('dialogValue')->contextMenu()])->action(fn () => null),
            ])->label('Field actions')]),
            TextInput::make('email')->contextMenu(),
            TextInput::make('disabled')->disabled()->contextMenu(),
            TextInput::make('readonly')->readOnly()->contextMenu(),
            TextInput::make('hidden')->hidden()->contextMenu(),
            TextInput::make('off')->contextMenu()->contextMenuCopyValue(false)->contextMenuClear(false)->contextMenuRevert(false),
            Toggle::make('toggle')->contextMenu(),
            Checkbox::make('checkbox')->contextMenu(),
            Select::make('multiple')->multiple()->options(['a' => 'A'])->contextMenu(),
            Section::make('Hidden parent')->hidden()->schema([TextInput::make('nestedHidden')->contextMenu()]),
            Group::make()->relationship('team')->schema([TextInput::make('name')->contextMenu()]),
            Repeater::make('rows')->schema([TextInput::make('value')->contextMenu()]),
        ]);
    }
}
