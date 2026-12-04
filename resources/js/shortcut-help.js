// 自動生成: Warp monorepo の shared/js/shortcut-help.js から bin/sync-shared でコピーしたもの。直すときは shared/ のほうを直す。
(() => {
    if (window.__warpShortcutHelp) return
    window.__warpShortcutHelp = true

    const prefix = 'fi-warp-shortcut-help-'
    const element = (tag, text, className) => {
        const node = document.createElement(tag)
        if (text !== undefined) node.textContent = text
        if (className) node.className = prefix + className
        return node
    }
    const modalOpen = () => [...document.querySelectorAll('dialog[open], [role="dialog"][aria-modal="true"], .fi-modal')]
        .some(node => !node.classList.contains(prefix + 'dialog') && !node.hidden && node.getAttribute('aria-hidden') !== 'true'
            && (node.matches('dialog[open]') || node.getClientRects().length > 0))

    function combination(value, data) {
        const result = element('span', undefined, 'keys')
        const mac = /Mac|iPhone|iPad|iPod/i.test(navigator.userAgentData?.platform || navigator.platform)
        const names = { Mod: mac ? '⌘' : 'Ctrl', Alt: mac ? '⌥' : 'Alt', Up: '↑', Down: '↓', Left: '←', Right: '→', Arrows: '↑ ↓ ← →', PageUp: 'Page Up', PageDown: 'Page Down', Plus: '+', Slash: '/', Click: data.click, Drag: data.drag, MenuKey: data.menu_key }
        value.split(' / ').forEach((candidate, index) => {
            if (index) result.append(document.createTextNode(` ${data.or} `))
            candidate.split(' ').forEach((step, index) => {
                if (index) result.append(document.createTextNode(` ${data.then} `))
                step.split('+').forEach((key, index) => {
                    if (index) result.append(document.createTextNode(' + '))
                    const named = /^(Shift|Ctrl|Enter|Esc|Space|Tab|Delete|Backspace|Home|End|F\d+)$/
                    const tokens = names[key] !== undefined ? [names[key]] : (named.test(key) ? [key] : Array.from(key.toUpperCase()))
                    tokens.forEach(token => result.append(element('kbd', token)))
                })
            })
        })
        return result
    }

    function open() {
        const source = document.getElementById('warp-shortcut-help-data')
        if (!source) return
        let data
        try { data = JSON.parse(source.textContent) } catch { return }
        const groups = data.groups.filter(group => {
            try { return !!document.querySelector(group.selector) } catch { return false }
        })
        const own = []
        const seen = new Set()
        document.querySelectorAll('[data-warp-shortcut][data-warp-shortcut-label]').forEach(node => {
            const keys = node.dataset.warpShortcut
            const label = node.dataset.warpShortcutLabel
            const id = JSON.stringify([keys, label])
            if (!seen.has(id)) { seen.add(id); own.push({ keys, label }) }
        })
        if (own.length) groups.push({ title: data.page, keys: own })
        if (!document.getElementById(prefix + 'style')) {
            const style = element('style')
            style.id = prefix + 'style'
            if (source.nonce) style.nonce = source.nonce
            style.textContent = `
.${prefix}dialog{box-sizing:border-box;position:fixed;inset:0;margin:auto;height:fit-content;width:min(42rem,calc(100vw - 2rem));max-height:80vh;overflow:auto;padding:1.5rem;border:1px solid var(--gray-300,#d1d5db);border-radius:.75rem;background:var(--gray-50,#f9fafb);color:var(--gray-950,#030712);font:inherit}
.${prefix}dialog::backdrop{background:rgb(0 0 0 / .5)}
.${prefix}header{display:flex;align-items:center;justify-content:space-between;gap:1rem}
.${prefix}dialog h2{font-size:1.25rem;margin:0;font-weight:600}
.${prefix}dialog h3{font-size:1rem;margin:1.25rem 0 .5rem;font-weight:600}
.${prefix}dialog dl{margin:0;display:grid;grid-template-columns:minmax(0,40%) 1fr;gap:.625rem 1.25rem;align-items:baseline}
.${prefix}dialog dt{line-height:1.9}
.${prefix}dialog dd{margin:0;overflow-wrap:anywhere}
.${prefix}dialog dd:lang(ko){word-break:keep-all}
.${prefix}dialog kbd{display:inline-block;min-width:1.6em;box-sizing:border-box;text-align:center;white-space:nowrap;font-family:inherit;font-size:.8125rem;line-height:1.4;border:1px solid var(--gray-300,#d1d5db);border-bottom-width:2px;border-radius:.3rem;padding:0 .35rem;background:var(--gray-100,#f3f4f6)}
.${prefix}close{font:inherit;color:inherit;background:transparent;border:1px solid var(--gray-300,#d1d5db);border-radius:.25rem;padding:.25rem .5rem;cursor:pointer}
.${prefix}close:focus-visible{outline:2px solid var(--primary-500,#6366f1);outline-offset:2px}
.${prefix}hint{margin:1.5rem 0 0;font-size:.875rem}
.dark .${prefix}dialog{background:var(--gray-900,#111827);color:var(--gray-100,#f3f4f6);border-color:var(--gray-600,#4b5563)}
.dark .${prefix}dialog kbd,.dark .${prefix}close{border-color:var(--gray-600,#4b5563)}
.dark .${prefix}dialog kbd{background:var(--gray-800,#1f2937)}
@media(forced-colors:active){.${prefix}dialog,.${prefix}dialog kbd,.${prefix}close{border:1px solid CanvasText}}`
            document.head.append(style)
        }
        const previous = document.activeElement
        const dialog = element('dialog', undefined, 'dialog')
        dialog.setAttribute('role', 'dialog')
        dialog.setAttribute('aria-modal', 'true')
        dialog.setAttribute('aria-labelledby', prefix + 'title')
        const header = element('div', undefined, 'header')
        const title = element('h2', data.title)
        title.id = prefix + 'title'
        const close = element('button', data.close, 'close')
        close.type = 'button'
        header.append(title, close)
        dialog.append(header)
        groups.forEach(group => {
            dialog.append(element('h3', group.title))
            const list = element('dl')
            group.keys.forEach(key => {
                const term = element('dt')
                term.append(combination(key.keys, data))
                list.append(term, element('dd', key.label))
            })
            dialog.append(list)
        })
        if (!groups.length) dialog.append(element('p', data.empty))
        // 案内の中の ? はキーの形で見せる（中国語の字体だと全角の「？」に見える）。何も無いときは「入力中は効かない」は要らない
        if (groups.length) {
            const hint = element('p', undefined, 'hint')
            const at = data.hint.indexOf('?')
            if (at < 0) hint.textContent = data.hint
            else hint.append(document.createTextNode(data.hint.slice(0, at)), element('kbd', '?'), document.createTextNode(data.hint.slice(at + 1)))
            dialog.append(hint)
        }
        const finish = () => {
            dialog.remove()
            if (previous?.isConnected) previous.focus()
        }
        close.addEventListener('click', () => dialog.close())
        dialog.addEventListener('close', finish, { once: true })
        dialog.addEventListener('cancel', event => { event.preventDefault(); dialog.close() })
        dialog.addEventListener('click', event => {
            const rect = dialog.getBoundingClientRect()
            if (event.target === dialog && (event.clientX < rect.left || event.clientX > rect.right || event.clientY < rect.top || event.clientY > rect.bottom)) dialog.close()
        })
        document.body.append(dialog)
        dialog.showModal()
        close.focus()
    }

    document.addEventListener('keydown', event => {
        if (event.key !== '?' || event.ctrlKey || event.metaKey || event.altKey || event.defaultPrevented || event.isComposing) return
        if (event.target instanceof Element && event.target.closest('input, textarea, select, [contenteditable]:not([contenteditable="false"])')) return
        if (modalOpen()) return
        const dialog = document.querySelector(`dialog.${prefix}dialog[open]`)
        if (dialog) { event.preventDefault(); dialog.close(); return }
        if (!document.getElementById('warp-shortcut-help-data')) return
        event.preventDefault()
        open()
    })
})()
