import { expect, it } from 'vitest'
import { reorderItem } from '../../resources/js/core/repeater.js'

it('moves a UUID item to either edge while preserving all other items and the source', () => {
    const keys = ['uuid-a', 'uuid-b', 'uuid-c']
    expect(reorderItem(keys, 'uuid-b', 'move_to_top')).toEqual(['uuid-b', 'uuid-a', 'uuid-c'])
    expect(reorderItem(keys, 'uuid-b', 'move_to_bottom')).toEqual(['uuid-a', 'uuid-c', 'uuid-b'])
    expect(keys).toEqual(['uuid-a', 'uuid-b', 'uuid-c'])
    expect(reorderItem(keys, 'uuid-a', 'move_to_top')).toEqual(keys)
    expect(reorderItem(keys, 'missing', 'move_to_top')).toEqual(keys)
    expect(reorderItem([], 'missing', 'move_to_bottom')).toEqual([])
})
