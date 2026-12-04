# Warp Context Menu

Right-click a Filament table row, cell, selection or page to use native Filament actions and search them.

<a href="https://demo.warpui.com/contextmenu"><img src="art/live-demo.png" alt="Try the live demo: demo.warpui.com/contextmenu" width="592"></a>

**Free and open source (MIT).**

![An invoice row with its context menu](art/screenshot-row.png)

- [Features](#features)
- [Installation](#installation)
  - [AI coding assistants (Laravel Boost)](#ai-coding-assistants-laravel-boost)
- [Usage](#usage)
- [Clipboard history (Warp Clipboard)](#clipboard-history-warp-clipboard)
- [Keyboard](#keyboard)
- [Touch](#touch)
- [Accessibility](#accessibility)
- [Security](#security)
- [Translations](#translations)
- [Testing](#testing)
- [Requirements](#requirements)
- [Support](#support)
- [License](#license)
- [More from Warp](#more-from-warp)

## Features

- **Actions evaluated per row.** Labels, icons, colors, badges, visibility, authorization and disabled states follow the clicked record.
- **Keep your existing actions.** One `->contextMenu()` reuses `recordActions()`. Forms, confirmation dialogs, notifications and redirects still belong to Filament.
- **Submenus and sections.** Use ordinary `ActionGroup` objects, or an explicit separator.
- **Bulk actions.** Right-click selected rows to use the toolbar's bulk actions, including Filament's all-pages selection.
- **Cell and page menus.** Add actions to any table column; reuse a page's header actions and navigation across page chrome without a trait.
- **Links and copying.** Copy cell text, a row as tab-separated columns, a link address, or a value provided by an action. Open underlying links in a new tab.
- **Search.** Type to filter, including actions inside submenus, with paths in the results and optional extra keywords.
- **Keyboard and touch.** ContextMenu key, Shift+F10, arrow navigation, visible shortcuts, and long press. Phone menus use a bottom sheet with Back navigation.
- **Light and dark mode, RTL and ten languages.** Uses Filament's colors and icons.
- **Tenant-aware lookup.** Records are resolved again through the table query; hidden or unauthorized action names and labels are not sent to the browser.

## Installation

Requires **Filament 5.9.0 or later** and PHP 8.3 or later.

```bash
composer require qalainau/filament-warp-contextmenu
php artisan filament:assets
```

Register the plugin in each panel provider:

```php
use Filament\Panel;
use Qalainau\FilamentWarpContextMenu\WarpContextMenuPlugin;

public function panel(Panel $panel): Panel
{
    return $panel
        ->id('admin')
        ->path('admin')
        ->plugin(WarpContextMenuPlugin::make());
}
```

No migration, custom column class or Livewire trait is required. After updating the package, run `php artisan filament:assets` again.

### AI coding assistants (Laravel Boost)

Warp Context Menu ships instructions for AI coding assistants such as Claude Code, Cursor and Codex. If your app uses [Laravel Boost](https://laravel.com/docs/boost), the assistant learns to reuse Filament actions, configure action search, and test menu payloads.

- **Guidelines** (`resources/boost/guidelines/core.md`): a short summary Boost adds to `CLAUDE.md`, `AGENTS.md` and other agent files. It points to this README in `vendor/`, so assistants read the documentation of the installed version.
- **Skill** `warp-contextmenu-development` (`resources/boost/skills/`): examples for each area and tests, loaded when the assistant works on Context Menu.

When `php artisan boost:install` asks "Which third-party AI guidelines/skills would you like to install?", select `qalainau/filament-warp-contextmenu`. To do it without the question, add the package to `boost.json` and run the command again:

```json
{
    "packages": ["qalainau/filament-warp-contextmenu"]
}
```

```bash
php artisan boost:install --guidelines --skills -n
```

## Usage

### Row actions

In your resource's `table()` method, reuse the actions already displayed on each row:

```php
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

public static function table(Table $table): Table
{
    return $table
        ->columns([TextColumn::make('number')])
        ->recordActions([EditAction::make(), DeleteAction::make()])
        ->contextMenu();
}
```

Or define a menu of its own. Actions passed to `contextMenu()` are registered with Filament without adding buttons to the row's action column:

```php
use App\Models\Invoice;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Table;
use Qalainau\FilamentWarpContextMenu\ContextMenu;

public static function table(Table $table): Table
{
    return $table->contextMenu([
        EditAction::make()->keyBindings(['mod+e']),
        ActionGroup::make([
            Action::make('markPaid')
                ->label('Paid')
                ->contextMenuKeywords(['payment', '入金'])
                ->contextMenuChecked(fn (Invoice $record): bool => $record->status === 'paid')
                ->disabled(fn (Invoice $record): bool => (float) $record->total === 0.0)
                ->tooltip('An invoice with no total cannot be paid')
                ->action(fn (Invoice $record) => $record->update(['status' => 'paid'])),
        ])->label('Status')->icon('heroicon-o-flag'),
        ActionGroup::make([
            Action::make('printInvoice')
                ->label('Print')
                ->url(fn (Invoice $record): string => route('invoices.print', $record))
                ->openUrlInNewTab(),
        ])->label('Share')->dropdown(false),
        ContextMenu::separator(),
        DeleteAction::make(),
    ]);
}
```

The `invoices.print` route in this example is an application route you provide. An action with `url()` follows its link, respecting `openUrlInNewTab()`, rather than mounting an action. Other actions mount through Filament, so your form, confirmation and authorization behave as they do for a normal action button. Disabled actions remain visible, cannot run, and show their `tooltip()` as the reason.

| Method | Arguments | Behavior |
| --- | --- | --- |
| `Table::contextMenu()` | `array\|Closure\|null $actions = null` | `null` reuses `recordActions()`; an array or closure supplies a separate menu. `[]` supplies no row actions. |
| `ContextMenu::separator()` | None | A divider. Leading, trailing and consecutive dividers are removed. |
| `Action::contextMenuChecked()` | `bool\|Closure $condition = true` | A checkable menu item with the evaluated state. |
| `Action::contextMenuKeywords()` | `array\|Closure $keywords` | Additional search terms. |
| `Action::contextMenuCopy()` | `Closure $value` | Copy an evaluated string instead of mounting the action. |

`ActionGroup` with its default dropdown becomes a submenu. `dropdown(false)` becomes a labeled section. Empty groups are removed.

Action names must be unique across the row and cell menus. They must also not conflict with a different action registered on the table. For example, `Action::make('send')` in both the row menu and an email column's menu throws a `LogicException`; call the cell action `emailCustomer` instead. To reuse a registered action, use the same action object or the no-argument `contextMenu()`.

### Menu heading (which record is this?)

On a large table it is easy to right-click one row and act on the row next to it. `contextMenuHeading()` puts a gray heading at the top of every row menu, so the person can see which record the menu belongs to before choosing an item.

```php
// Use the table's record title (recordTitleAttribute() or recordTitle()).
$table->contextMenu()->recordTitleAttribute('number')->contextMenuHeading();

// Or write your own heading for each record.
$table->contextMenu()->contextMenuHeading(
    fn (Invoice $record): string => "{$record->number} · {$record->status->getLabel()}",
);
```

| Argument | Behavior |
| --- | --- |
| not called (default) | No heading on desktop. The phone sheet shows the record title when the table has one, as before. |
| `true` | The record title, on desktop and on phones. Nothing is shown when the table has no record title. |
| `Closure` | Called with `$record` (and the model's class for type-hinted injection). Return a string, or `null` for no heading on that row. |
| `false` | No heading anywhere, including the phone sheet. |

The heading is plain text (HTML is shown as text). It is not a menu item: keyboard navigation and search skip it. When two or more selected rows open the bulk menu, the selected-count heading is shown instead.

### Selected records

![Actions for selected invoices](art/screenshot-bulk.png)

```php
use Filament\Actions\BulkAction;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

public static function table(Table $table): Table
{
    return $table
        ->toolbarActions([
            BulkAction::make('markSent')
                ->label('Mark as sent')
                ->requiresConfirmation()
                ->action(fn (Collection $records) => $records->each->update(['status' => 'sent']))
                ->deselectRecordsAfterCompletion(),
        ])
        ->contextMenu()
        ->contextMenuBulkActions();
}
```

| Method | Arguments | Behavior |
| --- | --- | --- |
| `Table::contextMenuBulkActions()` | `array\|Closure\|null $actions = null` | Reuses toolbar bulk actions by default; accepts a separate list of `BulkAction` objects and groups. |

Right-click a selected row when at least two records are selected to open the bulk menu, with a selected-count heading. Right-click an unselected row to open its own menu without changing the selection. Filament's all-pages selection is preserved. Bulk visibility and authorization do not depend on a single clicked record.

### Cell actions

```php
use App\Models\Invoice;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;

TextColumn::make('customer.email')
    ->label('Email')
    ->contextMenu([
        Action::make('emailCustomer')
            ->label('Email customer')
            ->url(fn (Invoice $record): string => 'mailto:'.$record->customer->email),
    ]);
```

`Column::contextMenu(array|Closure $actions)` works on ordinary Filament table columns. Cell actions are placed before the row actions and receive the row's record. Hidden and toggled-off columns do not contribute cell menus.

### Filter by a cell's value

Right-click a cell to show only its value or hide that value. This is opt-in:

```php
$table->contextMenuFilterByValue(); // Match visible column and filter names.

TextColumn::make('status')->contextMenuFilter('state'); // Explicit mapping, also enables menus.
TextColumn::make('customer.name')
    ->contextMenuFilter('customer', fn (Invoice $record) => $record->customer_id);
TextColumn::make('status')->contextMenuFilter(false); // Exclude this column from automatic matching.
```

| Method / argument | Purpose |
| --- | --- |
| `Table::contextMenuFilterByValue(bool $condition = true)` | Automatically match columns to filters of the same name. |
| `Column::contextMenuFilter(string|false $filter, ?Closure $value = null)` | Choose a filter name or disable automatic matching for a column. |
| `$value` | Resolve the filter value from the record; defaults to the column's state. Supports record injection by name or model type. |

Only `SelectFilter` and `TernaryFilter` are supported. An invalid explicit mapping throws `LogicException`; unmatched automatic mappings are skipped. Hidden filters and hidden or toggled-off columns contribute no items. Null, empty string and multiple cell values are skipped. Enums and models resolve to their values and keys.

“Show only” is checked when that value is the only active selection; clicking it again removes the filter. “Hide” is available only for a multiple select with known options containing that value, and only when another option remains. It removes the value from the current selection, or from all options if nothing is selected. Labels use the option label when available, otherwise the formatted cell text, limited to 40 characters.

Values are resolved again from the table's record on the server: the client sends only the record key, column name and mode, never a value. Changes apply immediately even with deferred filters, use Filament's session and selection handling, and return pagination to page 1.

### Column headers and table space

Configured tables enable two additional menus by default. Right-click a column header to sort ascending or descending, clear sorting, hide a toggleable column, or copy that column’s visible values with newlines. Sorting shows the current direction. Hidden columns never enter the capability payload.

Right-click table space, the toolbar or pagination to use `headerActions()`, select this page’s selectable rows, deselect all, reset filters, reload the table or copy visible columns and rows as TSV with a header row. Selection commands appear only on selectable tables; filter reset appears only when filters exist. These commands use Filament’s native sorting, column manager, selection and filter APIs.

```php
$table->contextMenu()->contextMenuHeaders(false); // Disable column-header menus.
$table->contextMenu()->contextMenuTable(false);   // Disable table-space menus.
```

The two boolean settings default to true. Table surfaces never fall back to the page menu, including when opted out.

### Page actions

Registering `WarpContextMenuPlugin::make()` enables page menus by default, everywhere outside tables: headers, form labels, infolists, widgets, sidebars, topbars and empty space. Disable with `WarpContextMenuPlugin::make()->pages(false)`.

Menus include the page’s visible, authorized header actions, Copy link to this page, Reload page, Back, Forward, Copy selected text when text is selected, and the Clipboard submenu when Warp Clipboard is installed and enabled. Back uses the same translated label as a sheet’s submenu navigation. Inputs keep their native menu (or the Warp Clipboard paste picker when it is installed).

For a separate action list, define this method on the page (no trait):

```php
public function getContextMenuActions(): array
{
    return [Action::make('help')->url('https://example.com/help')];
}
```

Field menus opted in with `contextMenu()` continue to work with `pages(false)`.

### Infolist entries

Entries offer Copy value by default, followed by page commands. Add native entry actions with `Entry::contextMenu(array|Closure)` or disable copying for one entry:

```php
use Filament\Infolists\Components\TextEntry;

TextEntry::make('email')->contextMenu([
    Action::make('emailCustomer')->url(fn ($record) => 'mailto:'.$record->email),
]);
TextEntry::make('private_note')->contextMenuCopyValue(false);
```

Entry actions use Filament’s schema action context and normal visibility and authorization checks. Hidden entries and entries inside hidden parents return no menu payload. `pages(false)` also disables entry menus.

### Form fields

On an edit page, people often change a field and then want the old value back, or want to jump to the record a select points to. Opt in with `contextMenu()` and right-click the field's label or the space around the input. The menu has your Filament actions, then **Copy value**, **Clear** and **Revert to saved value**, then the page actions (when page menus are on).

```php
use App\Filament\Resources\Customers\CustomerResource;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;

TextInput::make('number')->contextMenu(); // Only the built-in items.

Select::make('customer_id')
    ->relationship('customer', 'name')
    ->contextMenu([
        Action::make('openCustomer')
            ->label('Open customer')
            ->visible(fn (Get $get): bool => filled($get('customer_id')))
            ->url(fn (Get $get): ?string => $get('customer_id')
                ? CustomerResource::getUrl('edit', ['record' => $get('customer_id')])
                : null),
    ])
    ->contextMenuClear(false); // Keep Copy value and Revert, hide Clear.
```

**Revert to saved value** reloads that one field from the database with Filament's own `refreshFormData()`, the same way the edit page filled it. Other fields keep what you typed. **Clear** sets the field to empty (`null`, or `[]` for fields that hold a list).

| Method | Argument | Default |
| --- | --- | --- |
| `contextMenu()` | Array or closure of Actions, ActionGroups and `ContextMenu::separator()` | `[]` |
| `contextMenuCopyValue()` | Enable copying a nonempty value | `true` |
| `contextMenuClear()` | Enable clearing an editable field | `true` |
| `contextMenuRevert()` | Enable restoring the saved value | `true` |

Right-click an input, textarea, native select, or editable content to use the browser's menu; right-click its label or wrapper to use the field menu. Clear is unavailable for disabled or read-only fields and Toggle/Checkbox fields. Revert to saved value is available only for enabled fields directly under the main form's state path on EditRecord/ViewRecord pages with a record. Fields inside Repeater/Builder or relationship groups cannot revert. Fields inside action dialogs, and fields drawn in a Warp Repeater canvas row, are excluded. Field menus also work with `pages(false)`.

### Repeater and Builder items

Opt in with `contextMenu()` to right-click a single Repeater row or Builder block. This uses the item's native Filament actions, with the item label as the menu heading when configured on a Repeater. Inputs keep the browser menu; an opted-in field's label opens its field menu.

```php
Repeater::make('lines')
    ->schema([TextInput::make('product'), TextInput::make('qty')->numeric()])
    ->itemLabel(fn (array $state): ?string => $state['product'] ?? null)
    ->cloneable()
    ->collapsible()
    ->contextMenu();

Builder::make('blocks')->blocks([
    Block::make('heading')->schema([TextInput::make('text')]),
])->cloneable()->contextMenu([
    Action::make('inspect')->action(function (array $arguments, Builder $component) {
        $item = $component->getRawState()[$arguments['item']];
        // Inspect the selected block.
    }),
]);
```

Additional actions (an array or closure returning an array) appear only in the menu, not as buttons in the item header. They receive `$arguments['item']` (the item's key) and run through Filament like the native item actions. They appear first, followed by clone, movement, collapse/expand and delete, separated into groups.

| Item | Availability |
| --- | --- |
| Clone | `cloneable()` and below `maxItems()` |
| Move up / down | `reorderable()`; hidden at the corresponding edge |
| Move to top / bottom | Drag and drop reordering enabled and the native reorder action visible; hidden at the corresponding edge |
| Collapse / expand | `collapsible()`; matches the item's current collapsed state |
| Delete | `deletable()` and above `minItems()` |

All items respect native action visibility, authorization and disabled state. A disabled Repeater or Builder opens no item menu. Customizations through `cloneAction()`, `deleteAction()` and the other native action methods, including confirmation dialogs and permissions, continue to apply because the menu mounts Filament's own actions. Collapse/expand toggles the item's Alpine state locally. Item menus also work with `pages(false)`.

For nested repeaters/builders, the closest sortable item belongs exclusively to its nearest Repeater/Builder. If that inner component has no `contextMenu()`, its items do not open the outer component's menu. Right-click the outer item's own header to operate on the outer item.

### Links and copying

On a table cell, **Copy cell text** is available by default. On an underlying link, **Open link in new tab** and **Copy link address** are added in their own section after the copying actions.

```php
$table->contextMenuCopyCell(false); // bool $condition = true
$table->contextMenuLinks(false);    // bool $condition = true
```

For a value that differs from the displayed text:

```php
use App\Models\Invoice;
use Filament\Actions\Action;

Action::make('copyNumber')
    ->label('Copy invoice number')
    ->contextMenuCopy(fn (Invoice $record): string => $record->number);
```

These copies also write to the operating system clipboard. A clipboard permission failure is announced. **Copy row** joins the visible data cells with tabs, so you can paste into a spreadsheet; selection and action cells are omitted.

### Search

![Searching actions across submenus](art/screenshot-search.png)

Start typing in an open menu to search. Menus containing at least eight leaf actions show the search field immediately. Matching ignores case and accents, searches inside submenus and includes `contextMenuKeywords()`. Results are flattened and show the submenu path. Disabled actions remain searchable with their reason. An unmatched query shows an empty message. Enter runs the first result; arrows choose another. Escape clears a search first, then closes the menu.

### Browser menu and empty menus

Shift + right-click always leaves the browser's menu available. Input, textarea, select and editable content keep their native menus. Selected text keeps its native menu on tables; page menus offer Copy selected text. A row with no available actions or enabled conveniences falls back to the browser menu once its empty payload is known. On the first asynchronous lookup an empty result dismisses the loading menu; use Shift + right-click to explicitly open the browser menu.

Menus for up to **100 record keys** are prefetched in one request when the pointer enters the table. Further keys are truncated on the server. A Livewire update invalidates the cached menus. Hidden and unauthorized actions, including their names and labels, are omitted from the payload.

## Clipboard history (Warp Clipboard)

Clipboard history is provided by the separate **Warp Clipboard** plugin. When installed and enabled, it adds a Clipboard submenu to row, selection, page and entry menus.

Use `$table->contextMenuClipboard(false)` to hide that submenu for a table. **Copy row** remains available without Warp Clipboard.

See the [Warp Clipboard README](https://github.com/qalainau-labs/filament-warp-clipboard-docs) for setup and usage.

## Keyboard

| Key | Action |
| --- | --- |
| ContextMenu or Shift+F10 | Open for the focused row, or the last row under the pointer. |
| Type text | Search the open menu, including submenu actions. |
| ↑ / ↓ | Move through items (disabled items remain focusable so their reason can be read). |
| Home / End | First / last item. |
| → / ← | Open / leave a submenu; reversed in RTL. |
| Enter / Space | Activate the focused item; Enter in search runs the first result. |
| Escape | Leave a submenu, clear a search, or close and restore focus. |
| Tab | Close the menu. |
| Shift + right-click | Open the browser menu. |

Filament `keyBindings()` are displayed alongside their actions, using Mac or Ctrl notation as appropriate.

**Show these keys to your users (opt-in).** Call `->warpShortcutHelp()` on the panel (in your `PanelProvider`).
Then `?` opens a list of the keys that work on the current page, in the user's language, grouped by the Warp
components on that page. It does nothing while someone is typing in a field, and Esc closes it.
With several Warp plugins installed there is still one list. Without the call, pages are unchanged.

```php
return $panel
    // ...
    ->warpShortcutHelp(); // or ->warpShortcutHelp(fn (): bool => auth()->user()->prefers_shortcuts)
```

Add your own keys to the list with two attributes on any element of the page (`Mod` is ⌘ on a Mac and Ctrl elsewhere,
`/` separates alternatives):

```blade
<x-filament::button wire:click="save" data-warp-shortcut="Mod+S" data-warp-shortcut-label="{{ __('Save') }}">
```

## Touch

Hold a row for 500ms to open its menu. Moving more than 10px or scrolling cancels the hold. Below 640px the menu becomes a full-width bottom sheet with larger touch targets. Opening a submenu replaces the current level inside the sheet; **‹ Back** returns to the parent. Search remains inside the sheet. Menus close on outside interaction, outside scrolling, resizing or navigation.

## Accessibility

Menus use WAI-ARIA `menu`, `menuitem`, `menuitemcheckbox`, `separator` and `group` roles. Submenu triggers expose `aria-haspopup` and `aria-expanded`; disabled and checked states use `aria-disabled` and `aria-checked`. Search fields have labels. Copy feedback uses a `status` live region. Keyboard navigation restores the original focus when the menu closes. Reduced-motion preferences disable the opening animation.

## Security

Record keys received from the browser are looked up again through Filament's table query. A deleted record or a record outside the current tenant returns no actions. Only the first `__warpContextMenu` call in each Livewire request is evaluated; subsequent calls return an empty array. The request accepts at most 100 keys; sending extra keys does not bypass query scoping. Keep your resource query and policies configured as you would for ordinary table actions.

Visibility and authorization are evaluated before serialization. Hidden and unauthorized action names and labels are not disclosed. Clicking an executable action goes through Filament's normal mounting and authorization checks; a menu payload is not permission to run an action. Custom copy actions also respect a model's `view` policy when it defines one. `contextMenuCopy()` values are prefetched to the browser of anyone allowed to view the row as soon as the pointer enters it; do not use this API for secrets.

Labels, tooltips, copied text and search paths are rendered as text. Only icons generated by Filament are inserted as SVG markup. Do not pass user-supplied data to `icon()`. Navigation filters unsafe URL schemes.

## Content Security Policy (CSP nonce)

If your app sends a Content Security Policy without `'unsafe-inline'` in `script-src` and gives each response a nonce with Laravel's `Vite::useCspNonce()` (in a middleware, before the page is rendered), the plugin's inline scripts carry that nonce, so nothing is blocked. This is the small script that registers the plugin's Alpine components early on every panel page. Livewire and Filament add the same nonce to their own scripts. Without a nonce, the plugin outputs exactly the same HTML as before.

```php
use Illuminate\Support\Facades\Vite;

// In a middleware, before $next($request):
Vite::useCspNonce();

$response = $next($request);
$response->headers->set(
    'Content-Security-Policy',
    "script-src 'self' 'nonce-".Vite::cspNonce()."' 'unsafe-eval'",
);
```

Keep `'unsafe-eval'`: the Alpine.js bundled with Livewire evaluates `x-data` and `x-on` expressions with `new Function`.

## Translations

English, Japanese, German, French, Spanish, Italian, Brazilian Portuguese, Korean, simplified Chinese and traditional Chinese are included. The menu follows the application's locale. Labels you write in your own actions remain yours to translate.

```bash
php artisan vendor:publish --tag=filament-warp-contextmenu-translations
```

Overrides go to `lang/vendor/warp-contextmenu`. The translation namespace is `warp-contextmenu::contextmenu`.

## Testing

Ask your own table's Livewire component for a menu and inspect the returned payload. Set the authenticated user and current panel as in your other resource tests:

```php
use App\Filament\Resources\Invoices\Pages\ListInvoices;
use App\Models\Invoice;
use App\Models\User;
use Filament\Facades\Filament;
use Livewire\Livewire;

it('includes a copy action for the invoice', function () {
    $this->actingAs(User::factory()->create());
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $invoice = Invoice::factory()->create();
    $key = (string) $invoice->getKey();

    Livewire::test(ListInvoices::class)
        ->call('__warpContextMenu', [$key], 'record')
        ->assertReturned(function (array $payload) use ($key, $invoice): bool {
            $action = collect($payload[$key]['items'])->firstWhere('name', 'copyNumber');

            return $action['copyValue'] === $invoice->number;
        });
});
```

This example assumes the `copyNumber` action from “Links and copying” and application factories. Row payloads are keyed by record key and contain `items` and `cells` (keyed by column name). Each item contains its evaluated label, name, disabled state, URL and other display properties; groups contain `items`. Request `'bulk'` or `'page'` with `[]` for those menu payloads. For tenancy tests, set `Filament::setTenant($team, isQuiet: true)` before requesting and assert that another team's key returns empty `items` and `cells`.

## Requirements

- PHP 8.3 or later
- Laravel 12 or 13
- Filament 5.9.0 or later
- Filament's standard JavaScript and CSS assets

### Tested on

Release test records, including the PHP, Laravel and database combinations actually run, are published with the documentation. [See the results for each release](https://github.com/qalainau-labs/filament-warp-contextmenu-docs/tree/main/test-runs). See [`test-runs/`](test-runs/) when reading the published documentation. This plugin adds no database tables.

## Static analysis (PHPStan / Larastan)

The plugin ships a PHPStan extension for its Filament macros. With `phpstan/extension-installer`, it loads automatically. Otherwise add it to your PHPStan configuration alongside Larastan:

```neon
includes:
    - vendor/qalainau/filament-warp-contextmenu/extension.neon
```

## Troubleshooting

### `php artisan warp:doctor`

If something does not work after installing or updating, run:

```bash
php artisan warp:doctor
```

It checks every Warp plugin in your app at once and changes nothing: the installed versions and whether Filament and Livewire meet each plugin's minimum, whether `php artisan filament:assets` was run after the last update, whether all Warp migrations have run, saved rows that a tenant panel cannot see, and the queue (the `sync` driver, failed Warp jobs). It exits with code 1 when it finds an error, so you can also run it after a deploy. Add `--json` for a machine-readable report. `php artisan about` also shows a short "Warp" section (versions and assets).

When you contact support, please paste the output.

## Support

Questions and bug reports: [warpui.com/support](https://warpui.com/support?plugin=contextmenu).

## License

Warp Context Menu is free and open source under the MIT license. See [LICENSE.md](LICENSE.md).

## More from Warp

- [Warp Sheet](https://warpui.com/plugins/sheet) — Work with tabular data in a spreadsheet interface.
- [Warp Tree](https://warpui.com/plugins/tree) — Organize and browse hierarchical records.
- [Warp Scheduler](https://warpui.com/plugins/scheduler) — Plan work on a calendar and timeline.
- [Warp Quick Look](https://warpui.com/plugins/quicklook) — Preview related records without leaving the page.
- [Warp Split View](https://warpui.com/plugins/splitview) — Keep a list and record details side by side.
