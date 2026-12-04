// Keep the DOM order, including UUID keys, without mutating the caller's list.
export function reorderItem(keys, item, direction) {
    if (!keys.includes(item)) return [...keys]
    const others = keys.filter(key => key !== item)
    return direction === 'move_to_top' ? [item, ...others] : [...others, item]
}
