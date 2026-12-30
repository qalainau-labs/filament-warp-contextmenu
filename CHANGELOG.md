# Changelog

All notable changes to `qalainau/filament-warp-contextmenu` are documented here.

## [Unreleased]

## [1.3.3] - 2026-12-30

### Changed

- Updated the Laravel Boost guideline to ask AI coding assistants to compare existing Filament plugins (including Warp's paid plugins) before writing large business screens by hand. Assistants are instructed to state the price of any paid plugin and not to add one without the user's agreement.

## [1.3.2] - 2026-12-27

Run `php artisan filament:assets` after this update.

### Fixed

- Typing while the menu was still loading caused a JavaScript error and the letters were lost. The menu now searches with what you typed once its items arrive.

## [1.3.1] - 2026-12-26

Run `php artisan filament:assets` after this update.

### Security

- Text that a spreadsheet would run as a formula is now copied from a table, row or column as text, with a `'` in front. Numbers, amounts and units are copied as before, and when you copy a single cell only text that starts with `=` or `@` is changed.
- Copying one cell, field or value also keeps a spreadsheet from running it as a formula. A copied cell with line breaks or tabs stays one cell when you paste it into a spreadsheet.

### Fixed

- Opening the menu no longer logs a PHP deprecation on older Filament 5 versions (`TextColumn::$cachedStateCacheKey`).

## [1.3.0] - 2026-12-07

### Added

- `php artisan warp:doctor --database=<connection>` checks the migrations and the rows without a tenant on that database connection instead of the default one, for apps that keep the Warp tables on another connection.

### Fixed

- When the table redrew while a row menu was open (for example a table that polls), the highlight on the row the menu belongs to disappeared. The row now stays highlighted until the menu closes.

## [1.2.2] - 2026-12-07

### Fixed

- Table row menus work again with Filament 5.12.5: clicking an action that is only in the menu (or in a cell menu) did nothing, because the menu no longer told Filament which row it was for. Row actions you also show in the actions column were not affected.
- `php artisan warp:doctor` no longer repeats a table's "rows without a tenant" line once for every database on the same MySQL or PostgreSQL server that has a table with the same name (Laravel 12 and later). It now counts only the database the app uses, so the numbers are right too.

## [1.2.1] - 2026-12-05

### Removed

- The keyboard shortcuts list (`->warpShortcutHelp()` and the `?` key) has been removed. If you added `->warpShortcutHelp()` to a panel, delete that line.

## [1.2.0] - 2026-12-05

### Added

- `$table->contextMenuHeading()` shows a gray heading at the top of each row menu (the record title, or your own text from a closure), so people can see which record the menu belongs to. `false` also hides the record title on the phone sheet. Without it, menus look as before.
- Filter by a cell's value: with `$table->contextMenuFilterByValue()` (or `->contextMenuFilter('filter')` on a column), right-clicking a cell offers “Show only “Paid”” and, for multiple select filters, “Hide “Paid””. The value goes into the table's own `SelectFilter` or `TernaryFilter`, and the table reloads. The value is read again from the record on the server, so the browser cannot send a different value.
- Form field menus: `TextInput::make('phone')->contextMenu([...])` opens a menu from the field's label or the space around it, with your actions plus Copy value, Clear and Revert to saved value (on edit pages, one field is reloaded from the database). Right-clicking inside the input still opens the browser's menu. Field menus also work with `WarpContextMenuPlugin::make()->pages(false)`.
- Repeater and Builder item menus: `Repeater::make('lines')->contextMenu()` lets people right-click an item to clone it, move it up, down, to the top or to the bottom, collapse or expand it, or delete it. These are Filament's own item actions, so your confirmations and permissions still apply. You can add your own actions; they appear only in the menu. The item label is shown as the menu heading.
- Keyboard shortcuts list (opt-in): with `$panel->warpShortcutHelp()`, pressing `?` on any page of the panel (not while typing in a field) opens one list of the keys that work there, grouped by the Warp components on the page, in the user's language. Mark your own keys with `data-warp-shortcut="Mod+S" data-warp-shortcut-label="Save"`. With several Warp plugins installed there is still one list. Without the call, pages are unchanged.
- `php artisan warp:doctor` checks the installed Warp plugins in one go without changing anything: versions, the Filament and Livewire minimums, assets that were not published with `php artisan filament:assets`, migrations that have not run, saved rows without a tenant, and the queue. `php artisan about` shows a short "Warp" section. With several Warp plugins installed there is still one command and one section.
- Smooth scrolling stops when the device asks for reduced motion, and focus rings and selected states stay visible with Windows high contrast (forced colors) and the increase contrast setting: they are drawn with lines instead of colors and shadows only. Nothing changes for other users.

## [1.1.0] - 2026-12-01

### Added

- CSP nonce support: when the app gives responses a nonce with `Vite::useCspNonce()` (a Content Security Policy without `'unsafe-inline'`), the plugin adds it to the small inline script it adds to panel pages (early Alpine components). Without a nonce the HTML is unchanged.

## [1.0.2] - 2026-11-28

### Fixed

- On touch screens, in panels using `->spa(hasPrefetching: true)`, lifting the finger after a long press no longer opens the row's link and closes the menu that just opened. With prefetching, Filament's row links use `wire:navigate.hover`, which navigates on the mouse-up event the browser sends after the touch instead of on a click, so the existing click suppression did not catch it. The suppression now also lasts one second from when the finger is lifted, however long the press was.

## [1.0.1] - 2026-11-22

### Fixed

- Menu-only and cell-menu actions work again with Filament 5.12, which only mounts a table action for a record when it is one of the table's record actions. They are still not shown in the row's actions column.
- Lazy-loaded table components (relation managers and table widgets, which Filament loads lazily by default) no longer fail with a 500 error ("Typed property …::$table must not be accessed before initialization") on their first load. This affected every lazy table in the panel, including those without a context menu.

## [1.0.0] - 2026-11-21

### Added

- Row context menus with `$table->contextMenu()`, reusing the table's `recordActions()` or a separate list of native Filament actions. Each action is evaluated per record for visibility, authorization, label, icon, color, badge and disabled reason.
- `ActionGroup` submenus, labeled sections with `->dropdown(false)`, `ContextMenu::separator()`, `contextMenuChecked()` and displayed `keyBindings()`.
- Selected-row menus with the toolbar bulk actions or `contextMenuBulkActions()`, keeping Filament's all-pages selection.
- Cell menus with `Column::contextMenu()`, Copy cell text (`contextMenuCopyCell()`), Copy row, link actions (`contextMenuLinks()`) and copy actions with `contextMenuCopy()`.
- Column-header menus (sort, hide column, copy column; `contextMenuHeaders(false)`) and table-space menus (header actions, select all, deselect, reset filters, reload, copy table; `contextMenuTable(false)`).
- Page menus anywhere outside tables (header actions or `getContextMenuActions()`, copy page link, reload, back, forward, copy selected text; `WarpContextMenuPlugin::make()->pages(false)` turns them off) and infolist entry menus with `Entry::contextMenu()` and `contextMenuCopyValue()`.
- Search inside the menu, including submenus, with `contextMenuKeywords()`.
- Keyboard access (ContextMenu key, Shift+F10, arrows, Home/End, Escape), touch long press and a bottom sheet on phones. Shift + right-click always opens the browser menu.
- Records are looked up again through the table query (tenant-aware); hidden and unauthorized actions are never sent to the browser.
- Filament styling, light and dark mode, RTL and ten languages.
- With Warp Clipboard installed, a Clipboard submenu; `contextMenuClipboard(false)` hides it for one table.
- Laravel Boost guidelines and a development skill.
