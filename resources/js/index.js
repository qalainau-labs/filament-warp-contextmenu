import { reorderItem } from './core/repeater.js'
import { recordItems } from './core/filters.js'
import { surface, hideColumn, keyboardTarget } from './core/surfaces.js'
import { formatTsv, safeText } from './core/clipboard.js'
import { search, shouldShowSearch } from './core/search.js'
import { shouldCloseOnScroll } from './core/scroll.js'
import { safeUrl } from './core/url.js'
import { keepEdge, position, normalize, navigate, shortcut, longPress, safeTriangle, selectedLabel } from './core/menu.js'

let installed = false
let cache = new WeakMap()
let settledRows = new WeakMap()
let surfaceCache = new WeakMap()
let active = null
let lastTarget = null
let touch = null
let suppressClick = 0
let suppressNavigate = 0
const mobile = () => innerWidth < 640
const rtl = () => document.documentElement.dir === 'rtl'
const point = event => ({ x: event.clientX, y: event.clientY })
const el = (tag, className, text) => {
    const node = document.createElement(tag)
    node.className = className
    if (text != null) node.textContent = text
    return node
}

function targetFor(target) {
    if (!(target instanceof Element)) return null
    const row = target.closest('[wire\\:key*=".table.records."]')
    const key = row?.getAttribute('wire:key')?.match(/\.table\.records\.(.+)$/)?.[1]
    const table = target.closest('.fi-ta')
    const marker = table?.querySelector('[data-warp-context-menu-kind="record"]') ?? table?.querySelector('[data-warp-context-menu-config]')
    // Page chrome can live outside the page's Livewire root (sidebar/topbar).
    const pageMarker = target.closest('[wire\\:id]')?.querySelector('[data-warp-context-menu-kind="page"]') ?? document.querySelector('[data-warp-context-menu-kind="page"]')
    const nearest = target.closest('[data-warp-context-menu-entry], [data-warp-context-menu-field]')
    const entry = nearest?.matches('[data-warp-context-menu-entry]') ? nearest : null
    const field = nearest?.matches('[data-warp-context-menu-field]') ? nearest : null
    const repeaterItem = target.closest('[x-sortable-item]')
    const repeaterOwner = repeaterItem?.parentElement.closest('.fi-fo-repeater, .fi-fo-builder')
    const repeater = repeaterOwner?.matches('[data-warp-context-menu-repeater]') ? repeaterOwner : null
    const pageConfig = pageMarker ? JSON.parse(pageMarker.dataset.warpContextMenuConfig) : null
    const header = target.closest('[data-warp-context-menu-header]')
    const tableConfig = marker ? JSON.parse(marker.dataset.warpContextMenuConfig) : null
    const kind = surface({ table: !!table, record: !!key, header: !!target.closest('th'), entry: !!entry, field: !!field, repeater: !!repeater, pages: !!pageMarker && pageConfig.pages !== false, enabled: !!marker, headers: tableConfig?.headers, tableMenu: tableConfig?.tableMenu })
    const selected = table ? marker : pageMarker
    if (!selected || !kind) return null
    const pageComponentEl = pageMarker?.closest('[wire\\:id]')
    const componentEl = (['entry', 'field', 'repeater'].includes(kind) ? (field ?? entry ?? repeater).closest('[wire\\:id]') : null) ?? selected.closest('[wire\\:id]')
    const component = window.Livewire?.find(componentEl?.getAttribute('wire:id'))
    if (!component) return null
    const config = { ...JSON.parse(selected.dataset.warpContextMenuConfig), kind }
    return { row: key ? row : null, key, table, entry, field, repeater, repeaterItem, column: header?.dataset.warpContextMenuHeader, config, component, pageComponentEl, pageComponent: pageComponentEl ? window.Livewire?.find(pageComponentEl.getAttribute('wire:id')) : null, componentEl, target }

}

const scrollPosition = target => target === document
    ? { x: window.scrollX, y: window.scrollY }
    : { x: target.scrollLeft, y: target.scrollTop }

function openingScroll(target) {
    const positions = new Map([[document, scrollPosition(document)]])
    for (let node = target; node instanceof Element; node = node.parentElement) positions.set(node, scrollPosition(node))
    return positions
}

function nativeMenu(event) {
    if (event.shiftKey || event.target.closest('input, textarea, select, [contenteditable]:not([contenteditable="false"])')) return true
    const selection = window.getSelection()
    if (!selection || selection.isCollapsed || !selection.rangeCount) return false
    if (['page', 'entry'].includes(targetFor(event.target)?.config.kind)) return false
    return [...selection.getRangeAt(0).getClientRects()].some(rect => event.clientX >= rect.left && event.clientX <= rect.right && event.clientY >= rect.top && event.clientY <= rect.bottom)
}

function fetchRows(context) {
    let entry = cache.get(context.componentEl)
    if (entry) return entry
    const keys = [...context.table.querySelectorAll('[wire\\:key]')].map(row => row.getAttribute('wire:key').match(/\.table\.records\.(.+)$/)?.[1]).filter(Boolean).slice(0, 100)
    entry = context.component.$call('__warpContextMenu', keys, 'record').then(rows => { settledRows.set(context.componentEl, rows); return rows }).catch(() => { cache.delete(context.componentEl); return {} })
    cache.set(context.componentEl, entry)
    return entry
}

// Cache each surface independently: entries in one component have different payloads.
function surfaceRequest(context, kind = context.config.kind) {
    const page = kind === 'page' && ['entry', 'field'].includes(context.config.kind)
    const componentEl = page ? context.pageComponentEl ?? context.componentEl : context.componentEl
    const component = page ? context.pageComponent ?? context.component : context.component
    let entries = surfaceCache.get(componentEl)
    if (!entries) { entries = new Map(); surfaceCache.set(componentEl, entries) }
    const keys = kind === 'repeater' ? [context.repeater.dataset.warpContextMenuRepeater, context.repeaterItem.getAttribute('x-sortable-item')] : kind === 'field' ? [context.field.dataset.warpContextMenuField] : kind === 'entry' ? [context.entry.dataset.warpContextMenuEntry] : []
    const key = JSON.stringify([kind, keys])
    return { entries, key, component, keys, kind }
}

function fetchSurface(context, kind = context.config.kind) {
    const request = surfaceRequest(context, kind)
    let entry = request.entries.get(request.key)
    if (entry) return entry.promise
    entry = { settled: false }
    entry.promise = request.component.$call('__warpContextMenu', request.keys, kind).then(payload => {
        entry.payload = payload
        entry.settled = true
        return payload
    }).catch(() => { request.entries.delete(request.key); return null })
    request.entries.set(request.key, entry)
    return entry.promise
}

function settledSurface(context, kind = context.config.kind) {
    const request = surfaceRequest(context, kind)
    return request.entries.get(request.key)
}

function pageCopies(context, state) {
    const messages = context.config.messages
    const items = [
        { type: 'item', label: messages.copy_page_link, run: () => copy(location.href, state) },
        { type: 'item', label: messages.reload_page, run: () => location.reload() },
        { type: 'item', label: messages.back, run: () => history.back() },
        { type: 'item', label: messages.forward, run: () => history.forward() },
    ]
    const selectedText = window.getSelection()?.toString().trim()
    if (selectedText) items.push({ type: 'item', label: messages.copy_selection, run: () => copy(selectedText, state) })
    return items.filter(item => item.label)
}

function entryItems(context, payload, pageItems, state) {
    const items = [...(payload?.items ?? [])]
    if (payload?.copyValue) items.push({ type: 'item', label: context.config.messages.copy_value, run: () => copy(safeText((context.entry.querySelector('[data-warp-context-menu-entry-value]') ?? context.entry).innerText.trim()), state) })
    const owner = context.pageComponent ?? context.component
    const owned = items => items.map(item => ({ ...item, owner, ...(item.items ? { items: owned(item.items) } : {}) }))
    return [...items, { type: 'separator' }, ...owned(pageItems ?? [])]
}

function fieldItems(context, payload, pageItems, state) {
    const builtins = []
    const messages = context.config.messages
    const input = context.field.querySelector('input, textarea')
    const select = context.field.querySelector('select')
    let value = input?.value ?? (select ? [...select.selectedOptions].map(option => option.text).join(', ') : null)
    if (value == null && payload?.statePath) value = context.component.$get(payload.statePath)
    if (payload?.copyValue && ['string', 'number'].includes(typeof value) && String(value) !== '') {
        builtins.push({ type: 'item', label: messages.copy_value, run: () => copy(safeText(value), state) })
    }
    if (payload && Object.hasOwn(payload, 'clear')) builtins.push({ type: 'item', label: messages.clear_value, run: () => context.component.$set(payload.statePath, payload.clear) })
    if (payload?.revert) builtins.push({ type: 'item', label: messages.revert_value, run: () => context.component.$call('__warpContextMenuRevert', context.field.dataset.warpContextMenuField) })
    const owner = context.pageComponent ?? context.component
    const owned = items => items.map(item => ({ ...item, owner, ...(item.items ? { items: owned(item.items) } : {}) }))
    return [...(payload?.items ?? []), { type: 'separator' }, ...builtins, { type: 'separator' }, ...owned(pageItems ?? [])]
}

function repeaterItems(context, payload) {
    const itemKey = context.repeaterItem.getAttribute('x-sortable-item')
    const siblings = [...context.repeaterItem.parentElement.children].filter(item => item.hasAttribute('x-sortable-item'))
    const keys = siblings.map(item => item.getAttribute('x-sortable-item'))
    const scope = window.Alpine.$data(context.repeaterItem)
    return (payload?.items ?? []).flatMap(item => {
        const operation = item.operation ?? item.name
        if (['moveUp', 'move_to_top'].includes(operation) && keys[0] === itemKey) return []
        if (['moveDown', 'move_to_bottom'].includes(operation) && keys.at(-1) === itemKey) return []
        if (['collapse', 'expand'].includes(operation)) {
            if (typeof scope?.isCollapsed !== 'boolean' || (operation === 'expand') !== scope.isCollapsed) return []
            return [{ ...item, run: () => { scope.isCollapsed = !scope.isCollapsed } }]
        }
        if (['move_to_top', 'move_to_bottom'].includes(operation)) return [{ ...item, arguments: { items: reorderItem(keys, itemKey, operation) } }]
        return [item]
    })
}

function isKnownEmpty(context) {
    if (!context.row) {
        const entry = settledSurface(context)
        if (!entry?.settled) return false
        const kind = context.config.kind
        let items
        if (['entry', 'field'].includes(kind)) {
            const page = context.config.pages !== false ? settledSurface(context, 'page') : { settled: true, payload: [] }
            if (!page?.settled) return false
            items = (kind === 'field' ? fieldItems : entryItems)(context, entry.payload, page.payload, null)
        } else if (kind === 'repeater') items = repeaterItems(context, entry.payload)
        else if (kind === 'table' || kind === 'column') items = tableItems(context, entry.payload, null, null)
        else items = entry.payload ?? []
        if (context.config.pages !== false && ['page', 'entry', 'field'].includes(kind)) items = [...items, ...pageCopies(context, null)]
        if (context.config.pages !== false && ['page', 'entry', 'field'].includes(kind) && context.config.clipboardMenu !== false && window.WarpClipboard?.enabled()) return false
        return normalize(items).length === 0
    }
    const scope = window.Alpine.$data(context.table)
    if (context.config.bulk && scope.getSelectedRecordsCount?.() >= 2 && scope.isRecordSelected(context.key)) return false
    const row = settledRows.get(context.componentEl)?.[context.key]
    if (!row) return false
    const column = context.target.closest('[data-warp-context-menu-column]')?.dataset.warpContextMenuColumn
    return !(row.items?.length || row.cells?.[column]?.length || row.filters?.[column]?.length || context.config.messages.copy_row
        || (context.config.copyCell && context.target.closest('td, .fi-ta-col'))
        || (context.config.links && context.target.closest('a[href]')) || (context.config.clipboardMenu !== false && window.WarpClipboard?.enabled()))
}

function close(restore = false) {
    if (!active) return
    const previous = active
    active = null
    previous.resetConfirmation?.()
    previous.menu.remove()
    previous.scrollSpace?.remove()
    previous.context.row?.removeAttribute('data-warp-context-menu-open')
    previous.context.row?.classList.remove('fi-warp-contextmenu-open-row')
    if (restore && previous.focus?.isConnected) previous.focus.focus({ preventScroll: true })
}

function place(menu, anchor, submenu = false, previous = null) {
    if (mobile()) { menu.style.maxHeight = '80dvh'; return }
    const rect = menu.getBoundingClientRect()
    const viewport = { width: innerWidth, height: innerHeight }
    const pos = previous && !submenu ? keepEdge(previous, rect, viewport) : position(anchor, rect, viewport, rtl(), submenu)
    if (innerWidth >= 640 || submenu) {
        menu.style.left = `${pos.x}px`
        menu.style.top = `${pos.y}px`
    }
    menu.style.maxHeight = `${pos.maxHeight}px`
    return { x: pos.x, y: pos.y, height: menu.getBoundingClientRect().height, upward: pos.y < anchor.y }
}

async function copy(value, state) {
    try {
        await navigator.clipboard.writeText(value)
        announce(state.context.config.messages.copied)
    } catch {
        announce(state.context.config.messages.copy_failed)
    }
}

function announce(message) {
    let region = document.getElementById('warp-context-menu-status')
    if (!region) {
        region = el('div', 'fi-warp-contextmenu-menu-sr')
        region.id = 'warp-context-menu-status'
        region.setAttribute('role', 'status')
        document.body.append(region)
    }
    region.textContent = ''
    requestAnimationFrame(() => { region.textContent = message })
}

function activate(item, state, button) {
    if (item.disabled) return
    const confirmed = state.confirmButton === button
    state.resetConfirmation?.()
    if (item.confirm && !confirmed) {
        state.confirmButton = button
        button.querySelector('.fi-warp-contextmenu-menu-label').textContent = item.confirm
        button.setAttribute('aria-label', item.confirm)
        state.resetConfirmation = () => {
            button.querySelector('.fi-warp-contextmenu-menu-label').textContent = item.label
            button.setAttribute('aria-label', item.label)
            state.confirmButton = null
            state.resetConfirmation = null
        }
        return
    }
    if (item.stayOpen) { item.run(); return }
    if (item.copyValue != null) copy(safeText(item.copyValue), state)
    else if (item.run) item.run()
    else if (item.url) {
        const url = safeUrl(item.url, location.href)
        if (url) {
            if (item.newTab) window.open(url, '_blank', 'noopener,noreferrer')
            else location.assign(url)
        }
    } else if (state.kind === 'bulk') {
        window.Alpine.$data(state.context.table).mountAction(item.name, item.arguments ?? {}, { ...item.context, table: true, bulk: true })
    } else {
        ;(item.owner ?? state.context.component).$call('mountAction', item.name, item.arguments ?? {}, ['page', 'entry', 'field', 'repeater'].includes(state.kind) ? item.context ?? {} : state.kind === 'table' ? { ...item.context, table: true } : { ...item.context, table: true, recordKey: state.context.key })
    }
    close(true)
}

function renderItems(menu, items, state, parentButton = null) {
    const buttons = []
    let submenu = null
    let submenuButton = null
    let hoverOrigin = null
    let submenuTimer = null
    const host = menu.closest('.fi-warp-contextmenu-menu')
    const closeSubmenu = () => { state.resetConfirmation?.(); submenu?.remove(); host?.classList.remove('fi-warp-contextmenu-menu-has-submenu'); submenu = null; submenuButton?.setAttribute('aria-expanded', 'false'); submenuButton = null }
    const openSubmenu = (item, button) => {
        clearTimeout(submenuTimer)
        if (submenuButton === button && submenu?.isConnected) return submenu
        closeSubmenu()
        submenu = el('div', 'fi-warp-contextmenu-menu fi-warp-contextmenu-menu-submenu')
        submenu.setAttribute('role', 'menu')
        submenu.setAttribute('aria-label', item.label)
        ;(mobile() ? host : menu).append(submenu)
        submenuButton = button
        if (mobile()) {
            host.classList.add('fi-warp-contextmenu-menu-has-submenu')
            const back = el('button', 'fi-warp-contextmenu-menu-item fi-warp-contextmenu-menu-back', '‹ ' + state.context.config.messages.back)
            back.type = 'button'; back.setAttribute('role', 'menuitem')
            back.addEventListener('click', () => { closeSubmenu(); button.focus({ preventScroll: true }) })
            submenu.append(back)
        }
        submenu.addEventListener('pointerenter', () => clearTimeout(submenuTimer))
        const rect = button.getBoundingClientRect()
        renderItems(submenu, item.items, state, button)
        const parentRect = menu.getBoundingClientRect()
        place(submenu, { x: rtl() ? parentRect.left : parentRect.right, y: rect.top, left: parentRect.left, right: parentRect.right, bottom: rect.bottom }, true)
        button.setAttribute('aria-expanded', 'true')
        return submenu
    }
    for (const item of items) {
        if (item.type === 'separator') {
            const line = el('div', 'fi-warp-contextmenu-menu-separator'); line.setAttribute('role', 'separator'); menu.append(line); continue
        }
        if (item.type === 'section') {
            const group = el('div', 'fi-warp-contextmenu-menu-section')
            group.setAttribute('role', 'group'); group.setAttribute('aria-label', item.label ?? '')
            if (item.label) group.append(el('div', 'fi-warp-contextmenu-menu-heading', item.label))
            menu.append(group)
            renderItems(group, item.items, state, parentButton)
            continue
        }
        const button = el('button', 'fi-warp-contextmenu-menu-item fi-dropdown-list-item')
        button.type = 'button'; button.tabIndex = -1
        button.setAttribute('aria-label', item.label ?? '')
        button.setAttribute('role', item.checkable ? 'menuitemcheckbox' : 'menuitem')
        if (item.checkable) button.setAttribute('aria-checked', String(item.checked))
        button.setAttribute('aria-disabled', String(!!item.disabled))
        if (item.tooltip) button.title = item.tooltip
        const color = typeof item.color === 'string' ? item.color : null
        if (color && /^[a-z]+$/.test(color)) button.dataset.color = color
        if (item.color && typeof item.color === 'object') {
            for (const shade of [400, 600]) {
                const value = item.color[shade]
                if (typeof value === 'string' && CSS.supports('color', value)) button.style.setProperty(`--wcm-color-${shade}`, value)
            }
            button.dataset.customColor = 'true'
        }
        const icon = el('span', 'fi-warp-contextmenu-menu-icon', item.checked ? '✓' : '')
        // warp-safe-html: item.icon is only the SVG that Filament renders on the server (Menus::icon), never a user value.
        if (!item.checked && item.icon) icon.innerHTML = item.icon
        const label = el('span', 'fi-warp-contextmenu-menu-label', item.label)
        if (item.strong) { label.textContent = ''; label.append(el('strong', '', item.label)) }
        if (item.preview) label.append(el('span', 'fi-warp-contextmenu-menu-preview', item.preview.replace(/\s+/g, ' ')))
        if (item.detail) label.append(el('small', 'fi-warp-contextmenu-menu-detail', item.detail))
        if (item.disabled && item.tooltip) label.append(el('small', 'fi-warp-contextmenu-menu-detail', item.tooltip))
        if (item.path) label.append(el('small', 'fi-warp-contextmenu-menu-detail', item.path + ' › ' + item.label))
        button.append(icon, label)
        if (item.badge) button.append(el('span', 'fi-warp-contextmenu-menu-badge fi-badge', item.badge))
        if (item.shortcut) button.append(el('kbd', 'fi-warp-contextmenu-menu-shortcut', shortcut(item.shortcut, /Mac|iPhone|iPad/.test(navigator.platform))))
        if (item.type === 'submenu') {
            button.setAttribute('aria-haspopup', 'menu'); button.setAttribute('aria-expanded', 'false')
            button.append(el('span', 'fi-warp-contextmenu-menu-chevron', rtl() ? '‹' : '›'))
            button.addEventListener('click', () => openSubmenu(item, button).querySelector('button:not(:disabled)')?.focus())
            button.addEventListener('pointerenter', event => {
                clearTimeout(submenuTimer)
                if (!mobile() && event.pointerType !== 'touch') { hoverOrigin = point(event); openSubmenu(item, button) }
            })
        } else button.addEventListener('click', () => activate(item, state, button))
        button.addEventListener('pointerenter', event => {
            if (mobile() || event.pointerType === 'touch') return
            if (item.type === 'submenu') { button.focus({ preventScroll: true }); return }
            if (submenu && hoverOrigin) {
                const r = submenu.getBoundingClientRect(), edge = rtl() ? r.right : r.left
                if (safeTriangle(point(event), hoverOrigin, { x: edge, y: r.top }, { x: edge, y: r.bottom })) {
                    clearTimeout(submenuTimer); submenuTimer = setTimeout(closeSubmenu, 300); return
                }
            }
            button.focus({ preventScroll: true })
            if (item.type !== 'submenu') closeSubmenu()
        })
        buttons.push({ button, item }); menu.append(button)
    }
    if (menu.getAttribute('role') !== 'menu') return
    menu.onkeydown = event => {
        if (event.target.matches('input,textarea')) return
        if (event.target.closest('[role="menu"]') !== menu.closest('[role="menu"]')) return
        const all = [...menu.querySelectorAll('button')].filter(button => !button.closest('.fi-warp-contextmenu-menu-submenu') || button.closest('.fi-warp-contextmenu-menu-submenu') === menu)
        const index = all.indexOf(document.activeElement)
        const options = all.map(button => ({ type: button.getAttribute('aria-haspopup') ? 'submenu' : 'item', label: button.querySelector('.fi-warp-contextmenu-menu-label')?.textContent, disabled: false }))
        if (['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) {
            event.preventDefault(); event.stopPropagation(); all[navigate(options, index, event.key)]?.focus(); return
        }
        const forward = rtl() ? 'ArrowLeft' : 'ArrowRight', back = rtl() ? 'ArrowRight' : 'ArrowLeft'
        if (event.key === forward) {
            const selected = buttons.find(({ button }) => button === document.activeElement)
            if (selected?.item.type === 'submenu') { event.preventDefault(); event.stopPropagation(); openSubmenu(selected.item, selected.button).querySelector('button:not(:disabled)')?.focus() }
        } else if ((event.key === back || (event.key === 'Escape' && !state.query)) && parentButton) {
            state.resetConfirmation?.()
            event.preventDefault(); event.stopPropagation(); menu.parentElement?.classList.remove('fi-warp-contextmenu-menu-has-submenu'); menu.remove(); parentButton.setAttribute('aria-expanded', 'false'); parentButton.focus()

        }
    }
}

function draw(state, query = '') {
    const { menu, items, context } = state
    state.resetConfirmation?.()
    state.query = query
    menu.classList.remove('fi-warp-contextmenu-menu-has-submenu')
    menu.replaceChildren()
    const visible = query ? search(items, query) : items
    if (state.heading) menu.append(el('div', 'fi-warp-contextmenu-menu-heading', state.heading))
    if (query || state.showSearch) {
        const input = el('input', 'fi-warp-contextmenu-menu-search')
        input.type = 'search'; input.placeholder = context.config.messages.search_placeholder
        input.setAttribute('aria-label', input.placeholder); input.value = query
        input.addEventListener('input', () => {
            const value = input.value
            draw(state, value)
            const next = menu.querySelector('input')
            if (next) { next.focus(); next.setSelectionRange(value.length, value.length) }
            else menu.querySelector('button')?.focus()
        })
        input.addEventListener('keydown', event => {
            if (['ArrowDown', 'ArrowUp', 'Enter'].includes(event.key)) {
                event.preventDefault(); event.stopPropagation()
                const buttons = [...menu.querySelectorAll('button')].filter(button => !button.closest('.fi-warp-contextmenu-menu-submenu'))
                const button = event.key === 'ArrowUp' ? buttons.at(-1) : buttons[0]
                if (event.key === 'Enter') button?.click(); else button?.focus()
            }
        })
        menu.append(input)
    }
    if (!visible.length) menu.append(el('div', 'fi-warp-contextmenu-menu-heading', query ? context.config.messages.search_empty.replace(':query', query) : context.config.messages[`empty_${state.kind}`] ?? context.config.messages.empty))
    renderItems(menu, visible, state)
    const placement = place(menu, state.anchor, false, state.placement)
    state.placement ??= placement
}

function redrawClipboard(state) {
    state.items = state.items.map(item => item.clipboardMenu ? { ...item, items: clipboardItems(state) } : item)
    draw(state)
}

function clipboardEditor(state, entry = null) {
    close()
    window.WarpClipboard.openEditor(state.anchor, entry)
}

function clipboardItems(state) {
    const clipboard = window.WarpClipboard
    const labels = clipboard.messages
    const action = (label, run, stayOpen = false) => ({ type: 'item', label, run, stayOpen })
    const data = clipboard.entries()
    const section = kept => ({ type: 'section', label: labels[kept ? 'saved_section' : 'recent_section'], items: data.filter(entry => !!entry.kept === kept).map(entry => {
        const label = entry.name || entry.value.replace(/\s+/g, ' ')
        const detail = [entry.addedByUser ? labels.added_text : entry.source || document.title, clipboard.relativeTime(entry.time)].filter(Boolean).join(' · ')
        const copyEntry = () => copy(entry.value, state)
        const update = run => () => { run(); redrawClipboard(state) }
        return { type: 'submenu', label, detail, strong: !!entry.name, preview: entry.name ? entry.value : null, items: [
            action(labels.copy_again, copyEntry),
            action(labels[entry.kept ? 'unsave' : 'save'], update(() => clipboard.keep(entry.value, !entry.kept)), true),
            ...(entry.kept ? [action(labels.edit, () => clipboardEditor(state, entry), true)] : []),
            action(labels.delete, update(() => clipboard.remove(entry.value)), true),
        ], keywords: [entry.value, entry.name ?? ''] }
    }) })
    return normalize([
        section(true), section(false),
        ...(!data.length ? [action(labels.empty, () => {})] : []),
        ...(data.length ? [{ ...action(labels[data.some(entry => entry.kept) ? 'clear' : 'clear_all'], () => { clipboard.clear(); redrawClipboard(state) }, true), confirm: labels.confirm_clear }] : []),
        action('＋ ' + labels.add, () => clipboardEditor(state), true),
    ])
}

function tableItems(context, payload, state, scope) {
    if (!payload || Array.isArray(payload)) return []
    const messages = context.config.messages
    const action = (key, run, extra = {}) => ({ type: 'item', label: messages[key], run, ...extra })
    const cells = name => [...context.table.querySelectorAll('[data-warp-context-menu-column]')]
        .filter(cell => cell.dataset.warpContextMenuColumn === name && cell.getClientRects().length)
    const call = (method, ...args) => context.component.$call(method, ...args)
    if (context.config.kind === 'column') {
        const column = payload.columns?.[context.column]
        if (!column) return []
        const items = []
        if (column.sortable) {
            for (const direction of ['asc', 'desc']) items.push(action(`sort_${direction}`, () => call('sortTable', context.column, direction), { checkable: true, checked: payload.sortColumn === context.column && payload.sortDirection === direction }))
            items.push(action('sort_clear', () => call('sortTable', null, '')))
        }
        if (column.toggleable) items.push(action('hide_column', () => call('applyTableColumnManager', hideColumn(context.component.$get('tableColumns'), context.column))))
        items.push(action('copy_column', () => copy(formatTsv(cells(context.column).map(cell => [cell.innerText.trim()])), state)))
        return items
    }
    const items = [...(payload.items ?? []), { type: 'separator' }]
    if (payload.selectable) items.push(action('select_page', () => scope.selectRecords(scope.getRecordsOnPage())), action('deselect_all', () => scope.deselectAllRecords()))
    if (payload.filters) items.push(action('reset_filters', () => call('resetTableFiltersForm')))
    items.push(action('reload_table', () => call('$refresh')), action('copy_table', () => {
        const headers = [...context.table.querySelectorAll('[data-warp-context-menu-header]')].filter(header => header.getClientRects().length)
        const columns = headers.map(header => cells(header.dataset.warpContextMenuHeader))
        const lines = [headers.map(header => header.innerText.trim())]
        for (let i = 0; i < Math.max(0, ...columns.map(column => column.length)); i++) lines.push(columns.map(column => column[i]?.innerText.trim() ?? ''))
        copy(formatTsv(lines), state)
    }))
    return items
}

async function open(context, anchor, keyboard = false) {
    close()
    const scope = context.table ? window.Alpine.$data(context.table) : null
    const bulk = context.row && context.config.bulk && scope?.getSelectedRecordsCount?.() >= 2 && scope.isRecordSelected(context.key)
    const kind = bulk ? 'bulk' : context.config.kind
    const menu = el('div', 'fi-warp-contextmenu-menu')
    menu.setAttribute('role', 'menu'); menu.setAttribute('aria-label', context.config.messages[`label_${kind}`])
    const state = { context, menu, kind, scroll: openingScroll(context.target), sheet: mobile(), focus: document.activeElement }
    active = state
    context.row?.setAttribute('data-warp-context-menu-open', '')
    context.row?.classList.add('fi-warp-contextmenu-open-row')
    menu.append(el('div', 'fi-warp-contextmenu-menu-heading', context.config.messages.loading)); document.body.append(menu); place(menu, anchor)
    let items
    const copies = [], links = []
    if (kind === 'record') {
        const rows = await fetchRows(context)
        const row = rows[context.key] ?? (await context.component.$call('__warpContextMenu', [context.key], 'record').catch(() => ({})))[context.key]
        state.heading = row?.heading || (state.sheet ? row?.title : null) || null
        const column = context.target.closest('[data-warp-context-menu-column]')?.dataset.warpContextMenuColumn
        items = recordItems(row, column, (mode) => context.component.$call('__warpContextMenuFilter', context.key, column, mode))
        const cell = context.target.closest('td, .fi-ta-col')
        if (cell && context.config.copyCell) copies.push( { type: 'item', label: context.config.messages.copy_cell, run: () => copy(formatTsv([[cell.innerText.trim()]]), state) })
        const link = context.target.closest('a[href]')
        if (link && context.config.links) links.push( { type: 'item', label: context.config.messages.open_link_new_tab, url: link.href, newTab: true }, { type: 'item', label: context.config.messages.copy_link, run: () => copy(link.href, state) })
    } else if (kind === 'column' || kind === 'table') {
        const payload = await fetchSurface(context)
        items = tableItems(context, payload, state, scope)
    } else if (kind === 'repeater') {
        const payload = await fetchSurface(context)
        if (active !== state) return
        if (Array.isArray(payload) && !payload.length) { close(); return }
        state.heading = payload?.heading
        items = repeaterItems(context, payload)
    } else if (['entry', 'field'].includes(kind)) {
        const [payload, pageItems] = await Promise.all([fetchSurface(context), context.config.pages !== false ? fetchSurface(context, 'page') : []])
        items = (kind === 'field' ? fieldItems : entryItems)(context, payload, pageItems, state)
    } else {
        items = kind === 'page' ? await fetchSurface(context) ?? [] : await context.component.$call('__warpContextMenu', [], kind).catch(() => [])
    }
    if (context.config.pages !== false && ['page', 'entry', 'field'].includes(kind)) copies.push(...pageCopies(context, state))
    if (active !== state) return
    menu.replaceChildren()
    items = normalize(items)
    state.showSearch = shouldShowSearch(items)
    if (bulk) state.heading = selectedLabel(context.config.selectedCount, scope.getSelectedRecordsCount(), context.config.locale)
    if (kind === 'record' && context.row && context.config.messages.copy_row) copies.push({ type: 'item', label: context.config.messages.copy_row, run: () => copy(formatTsv([[...context.row.querySelectorAll('td')].filter(cell => cell.getClientRects().length && !cell.querySelector('input[type=checkbox]') && !cell.querySelector('.fi-ta-actions')).map(cell => cell.innerText.trim())]), state) })
    if ((['record', 'bulk'].includes(kind) || (context.config.pages !== false && ['page', 'entry', 'field'].includes(kind))) && context.config.clipboardMenu !== false && window.WarpClipboard?.enabled()) {
        copies.push({ type: 'submenu', clipboardMenu: true, label: window.WarpClipboard.messages["clipboard"], items: clipboardItems(state) })
    }
    items = normalize([...items, ...(copies.length ? [{ type: 'separator' }, ...copies] : []), ...(links.length ? [{ type: 'separator' }, ...links] : [])])
    state.items = items
    state.anchor = anchor
    draw(state, state.typed)
    if (state.sheet && context.row) {
        const row = context.row.getBoundingClientRect()
        const sheetTop = innerHeight - menu.offsetHeight
        const distance = row.height > sheetTop ? row.top : Math.max(0, row.bottom - sheetTop + 8)
        const remaining = Math.max(0, document.documentElement.scrollHeight - innerHeight - window.scrollY)
        if (distance > remaining) {
            state.scrollSpace = el('div', '')
            state.scrollSpace.setAttribute('aria-hidden', 'true')
            state.scrollSpace.style.cssText = `height:${Math.ceil(distance - remaining)}px;flex-shrink:0;grid-column:1 / -1`
            document.body.append(state.scrollSpace)
        }
        if (distance) window.scrollBy({ top: distance, behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' })
    }
    const searching = state.typed ? menu.querySelector('input') : null
    ;(searching ?? menu.querySelector(keyboard ? 'button' : 'input,button'))?.focus({ preventScroll: true })
    searching?.setSelectionRange(state.typed.length, state.typed.length)
}

function bootstrap(marker) {
    const config = JSON.parse(marker.dataset.warpContextMenuConfig)
    if (!document.getElementById('warp-context-menu-css')) {
        const link = document.createElement('link'); link.id = 'warp-context-menu-css'; link.rel = 'stylesheet'; link.href = config.css; document.head.append(link)
    }
    if (installed) return
    installed = true
    // Stop at window capture before document listeners that may navigate themselves.
    window.addEventListener('alpine:navigate', event => {
        if (suppressNavigate > Date.now()) {
            suppressNavigate = 0
            event.preventDefault()
            event.stopImmediatePropagation()
        }
    }, true)
    document.addEventListener('contextmenu', event => {
        if (event.defaultPrevented) return
        if (nativeMenu(event)) return
        const context = targetFor(event.target)
        if (!context || isKnownEmpty(context)) return
        event.preventDefault(); open(context, point(event))
    })
    document.addEventListener('pointerover', event => {
        const pointed = targetFor(event.target)
        if (['record', 'column', 'entry', 'field', 'repeater'].includes(pointed?.config.kind)) lastTarget = event.target
        const context = pointed ?? targetFor(event.target.closest?.('.fi-ta')?.querySelector('[wire\\:key*=".table.records."]'))
        if (!context) return
        if (context.row) {
            fetchRows(context)
        } else {
            fetchSurface(context)
            if (context.config.pages !== false && ['entry', 'field'].includes(context.config.kind)) fetchSurface(context, 'page')
        }
    }, { passive: true })
    document.addEventListener('keydown', event => {
        if (active && event.key === 'Escape') {
            event.preventDefault()
            if (active.query) { draw(active); active.menu.querySelector('input,button')?.focus() } else close(true)
            return
        }
        if (active && !event.target.matches('input,textarea') && event.key.length === 1 && !event.ctrlKey && !event.metaKey && event.key !== ' ') {
            event.preventDefault()
            // 項目が届く前は描けないので、打った字を覚えておき、届いたら検索に使う
            if (!active.items) { active.typed = (active.typed ?? '') + event.key; return }
            draw(active, (active.query ?? '') + event.key); const input = active.menu.querySelector('input'); input?.focus(); return
        }
        if (active && event.key === 'Tab') { close(); return }
        if (event.key !== 'ContextMenu' && !(event.shiftKey && event.key === 'F10')) return
        if (event.target.closest('input, textarea, select, [contenteditable]:not([contenteditable="false"])')) return
        const focused = targetFor(event.target)
        const hovered = lastTarget?.isConnected ? targetFor(lastTarget) : null
        const source = keyboardTarget({ focused: focused?.config.kind, hovered: hovered?.config.kind })
        const context = source === 'focused' ? focused : source === 'hovered' ? hovered : null
        if (!context) return
        event.preventDefault()
        const r = (context.row ?? context.target).getBoundingClientRect()
        open(context, { x: r.left + 16, y: r.top + 16 }, true)
    })
    document.addEventListener('pointerdown', event => {
        if (active && !active.menu.contains(event.target)) close()
        if (event.pointerType !== 'touch' || nativeMenu(event)) return
        const context = targetFor(event.target)
        if (!context) return
        const start = point(event), started = Date.now()
        touch = { start, current: start, timer: setTimeout(() => {
            if (touch && longPress(start, touch.current, Date.now() - started)) { touch.opened = true; suppressClick = Date.now() + 1000; open(context, start) }
        }, 500) }
    }, { passive: true })
    const cancelTouch = () => { clearTimeout(touch?.timer); touch = null }
    document.addEventListener('pointermove', event => {
        if (!touch) return
        touch.current = point(event)
        if (Math.hypot(touch.current.x - touch.start.x, touch.current.y - touch.start.y) > 10) cancelTouch()
    }, { passive: true })
    const releaseTouch = event => {
        if (event.pointerType === 'touch' && touch?.opened) {
            suppressNavigate = Date.now() + 1000
            suppressClick = Date.now() + 1000
        }
        cancelTouch()
    }
    document.addEventListener('pointerup', releaseTouch, { passive: true })
    document.addEventListener('pointercancel', releaseTouch, { passive: true })
    document.addEventListener('click', event => { if (suppressClick > Date.now()) { suppressClick = 0; event.preventDefault(); event.stopImmediatePropagation(); return } if (active && !active.menu.contains(event.target)) close() }, true)
    document.addEventListener('scroll', event => {
        cancelTouch()
        if (active && shouldCloseOnScroll({ sheet: active.sheet, insideMenu: active.menu.contains(event.target), start: active.scroll.get(event.target), current: scrollPosition(event.target) })) close()
    }, true)
    window.addEventListener('resize', () => close())
    document.addEventListener('livewire:navigated', () => { close(); cancelTouch(); cache = new WeakMap(); settledRows = new WeakMap(); surfaceCache = new WeakMap(); lastTarget = null })
    window.Livewire.hook('morph.removed', ({ el }) => { if (active?.context.row && el.contains(active.context.row)) close() })
    window.Livewire.hook('morph.updating', ({ component }) => { cache.delete(component.el); settledRows.delete(component.el); surfaceCache.delete(component.el) })
    window.Livewire.hook('morphed', () => {
        const row = active?.context.row
        if (!row?.isConnected) return
        row.setAttribute('data-warp-context-menu-open', '')
        row.classList.add('fi-warp-contextmenu-open-row')
    })
}

export default function warpContextMenu() {
    return { init() { bootstrap(this.$el) } }
}
