<?php

use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

function warpContextMenuConsumer(Table $table): array
{
    return [
        $table->contextMenuFilterByValue()->contextMenuHeading()->contextMenu()->contextMenuBulkActions()->contextMenuCopyCell(false)->contextMenuLinks(false)->contextMenuClipboard(false)->contextMenuHeaders(false)->contextMenuTable(false),
        TextInput::make('phone')->contextMenu()->contextMenuCopyValue(false)->contextMenuClear(false)->contextMenuRevert(false)->label('Phone'),
        TextEntry::make('email')->contextMenu([Action::make('entryMail')])->contextMenuCopyValue(false)->label('Email'),
        TextColumn::make('email')->contextMenuFilter('email')->contextMenu([Action::make('mail')])->searchable(),
        Action::make('status')->contextMenuChecked(true)->contextMenuKeywords(['paid'])->contextMenuCopy(fn () => 'INV-1')->label('Status'),
    ];
}

/** キー操作の一覧（? で開く）：どの Warp のプラグインも登録するパネルのマクロ */
function warpContextMenuShortcutHelpConsumer(\Filament\Panel $panel): \Filament\Panel
{
    return $panel->warpShortcutHelp()->warpShortcutHelp(fn (): bool => true);
}
