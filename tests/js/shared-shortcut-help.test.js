// 自動生成: Warp monorepo の shared/tests/js/shortcut-help.test.js から bin/sync-shared でコピーしたもの。直すときは shared/ のほうを直す。
// @vitest-environment happy-dom
import { readFileSync } from 'node:fs'
import { join } from 'node:path'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

const script = readFileSync(join(process.cwd(), 'resources/js/shortcut-help.js'), 'utf8')
const listeners = []
const key = (options = {}, target = document.body) => {
    const event = new KeyboardEvent('keydown', { key: '?', bubbles: true, cancelable: true, ...options })
    target.dispatchEvent(event)
    return event
}
const dialog = () => document.querySelector('dialog[open]')
const data = () => JSON.parse(document.getElementById('warp-shortcut-help-data').textContent)
const setData = value => { document.getElementById('warp-shortcut-help-data').textContent = JSON.stringify(value) }

beforeEach(() => {
    document.body.innerHTML = '<button id="previous">Before</button><div class="present"></div><script type="application/json" id="warp-shortcut-help-data"></script>'
    document.head.innerHTML = ''
    delete window.__warpShortcutHelp
    setData({ title: 'Keyboard shortcuts', close: 'Close', empty: 'Nothing here', page: 'This page', hint: 'Press ?', or: 'or', then: 'then', click: 'Click', drag: 'Drag', menu_key: 'Menu key', groups: [
        { title: 'Visible', selector: '.present', keys: [{ keys: 'Mod+S', label: 'Save' }] },
        { title: 'Absent', selector: '.absent', keys: [{ keys: 'Esc', label: 'Cancel' }] },
    ] })
    HTMLDialogElement.prototype.showModal = function () { this.setAttribute('open', '') }
    HTMLDialogElement.prototype.close = function () { this.removeAttribute('open'); this.dispatchEvent(new Event('close')) }
    const add = document.addEventListener.bind(document)
    vi.spyOn(document, 'addEventListener').mockImplementation((type, listener, options) => {
        if (type === 'keydown') listeners.push(listener)
        add(type, listener, options)
    })
    window.eval(script)
})
afterEach(() => {
    for (const listener of listeners.splice(0)) document.removeEventListener('keydown', listener)
    vi.restoreAllMocks()
})

describe('shortcut help', () => {
    it('opens and toggles using ?, exposing a labelled dialog and matching groups only', () => {
        expect(key().defaultPrevented).toBe(true)
        expect(dialog().getAttribute('role')).toBe('dialog')
        expect(document.getElementById(dialog().getAttribute('aria-labelledby')).textContent).toBe('Keyboard shortcuts')
        expect(dialog().textContent).toContain('Visible')
        expect(dialog().textContent).not.toContain('Absent')
        key()
        expect(dialog()).toBeNull()
    })
    it.each(['input', 'textarea', 'select', 'div[contenteditable]', 'span-in-editable'])('ignores typing in %s', type => {
        const node = document.createElement(type === 'div[contenteditable]' || type === 'span-in-editable' ? 'div' : type)
        if (type.includes('editable')) node.setAttribute('contenteditable', 'true')
        if (type === 'span-in-editable') node.append(document.createElement('span'))
        document.body.append(node)
        key({}, node.firstChild || node)
        expect(dialog()).toBeNull()
    })
    it.each([{ ctrlKey: true }, { metaKey: true }, { altKey: true }, { isComposing: true }])('ignores modified or composing events %j', options => {
        key(options)
        expect(dialog()).toBeNull()
    })
    it('respects preventDefault from the component', () => {
        const node = document.querySelector('.present')
        node.addEventListener('keydown', event => event.preventDefault())
        key({}, node)
        expect(dialog()).toBeNull()
    })
    it('ignores other open native or visible Filament dialogs', () => {
        const other = document.createElement('dialog')
        document.body.append(other)
        other.showModal()
        key()
        expect(document.querySelector('.fi-warp-shortcut-help-dialog')).toBeNull()
        other.remove()
        const modal = document.createElement('div')
        modal.className = 'fi-modal'
        modal.getClientRects = () => [new DOMRect()]
        document.body.append(modal)
        key()
        expect(dialog()).toBeNull()
    })
    it('closes on Esc (native cancel) and restores focus', () => {
        const previous = document.getElementById('previous')
        previous.focus()
        key()
        expect(dialog().contains(document.activeElement)).toBe(true)
        dialog().dispatchEvent(new Event('cancel', { cancelable: true }))
        expect(dialog()).toBeNull()
        expect(document.activeElement).toBe(previous)
    })
    it('closes using the button or the backdrop', () => {
        key()
        dialog().querySelector('button').click()
        expect(dialog()).toBeNull()
        key()
        dialog().dispatchEvent(new MouseEvent('click', { clientX: -1 }))
        expect(dialog()).toBeNull()
    })
    it('adds unique page keys as text after plugin groups', () => {
        for (let i = 0; i < 2; i++) {
            const node = document.createElement('button')
            node.dataset.warpShortcut = 'Mod+S'
            node.dataset.warpShortcutLabel = '<img src=x onerror=alert(1)>'
            document.body.append(node)
        }
        key()
        expect([...dialog().querySelectorAll('h3')].map(node => node.textContent)).toEqual(['Visible', 'This page'])
        expect([...dialog().querySelectorAll('dd')].map(node => node.textContent)).toEqual(['Save', '<img src=x onerror=alert(1)>'])
        expect(dialog().querySelector('img')).toBeNull()
    })
    it('shows the empty text and reads fresh JSON after body navigation', () => {
        setData({ ...data(), groups: [] })
        key()
        expect(dialog().textContent).toContain('Nothing here')
        dialog().close()
        const source = document.getElementById('warp-shortcut-help-data')
        const replacement = source.cloneNode(true)
        source.replaceWith(replacement)
        setData({ ...data(), title: 'New page' })
        key()
        expect(dialog().querySelector('h2').textContent).toBe('New page')
    })
    it.each([['MacIntel', '⌘'], ['Win32', 'Ctrl']])('formats Mod on %s', (platform, expected) => {
        vi.spyOn(navigator, 'platform', 'get').mockReturnValue(platform)
        key()
        expect(dialog().querySelector('kbd').textContent).toBe(expected)
    })
    it('formats alternatives, sequences, symbols and translated gestures', () => {
        const value = data()
        value.groups[0].keys[0].keys = 'G M / Alt+Arrows / Plus / Slash / Space+Drag / MenuKey / Click / PageUp / PageDown'
        setData(value)
        key()
        expect([...dialog().querySelectorAll('dt kbd')].map(node => node.textContent)).toEqual(['G', 'M', 'Alt', '↑ ↓ ← →', '+', '/', 'Space', 'Drag', 'Menu key', 'Click', 'Page Up', 'Page Down'])
        expect(dialog().querySelector('dt').textContent).toContain('G then M or')
    })
    it('shows the ? in the hint as a key, and no hint when nothing is listed', () => {
        const value = data()
        value.hint = 'Press ? to open.'
        setData(value)
        key()
        const hint = dialog().querySelector('.fi-warp-shortcut-help-hint')
        expect(hint.textContent).toBe('Press ? to open.')
        expect(hint.querySelector('kbd').textContent).toBe('?')
        dialog().close()
        value.groups = []
        setData(value)
        key()
        expect(dialog().querySelector('.fi-warp-shortcut-help-hint')).toBeNull()
        expect(dialog().textContent).toContain(value.empty)
    })
    it('registers one listener and one style after loading twice', () => {
        window.eval(script)
        expect(listeners).toHaveLength(1)
        key()
        expect(document.querySelectorAll('dialog')).toHaveLength(1)
        dialog().close()
        key()
        expect(document.querySelectorAll('style')).toHaveLength(1)
    })
})
