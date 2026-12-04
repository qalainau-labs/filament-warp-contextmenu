import { describe, it, expect, vi } from 'vitest'
import { recordItems } from '../../resources/js/core/filters.js'

describe('cell filter items', () => {
    it('places filters after cells and separates the record actions', () => {
        const apply = vi.fn()
        const items = recordItems({ cells: { status: [{ name: 'cell' }] }, filters: { status: [{ name: 'only', mode: 'clear', checkable: true, checked: true, detail: 'Status' }] }, items: [{ name: 'record' }] }, 'status', apply)
        expect(items.map(item => item.name ?? item.type)).toEqual(['cell', 'only', 'separator', 'record'])
        expect(items[1]).toMatchObject({ checkable: true, checked: true, detail: 'Status' })
        items[1].run()
        expect(apply).toHaveBeenCalledExactlyOnceWith('clear')
    })
    it('keeps the original cell and row menu when there are no filters', () => {
        expect(recordItems({ cells: { name: [{ name: 'cell' }] }, items: [{ name: 'row' }] }, 'name', vi.fn())).toEqual([{ name: 'cell' }, { name: 'row' }])
    })
    it('does not add a trailing separator or include another column', () => {
        expect(recordItems({ filters: { status: [{ mode: 'only' }] } }, 'status', vi.fn())).toHaveLength(1)
        expect(recordItems({ filters: { status: [{ mode: 'only' }] } }, 'name', vi.fn())).toEqual([])
    })
})
