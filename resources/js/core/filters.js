export function recordItems(row, column, apply) {
    const cells = row?.cells?.[column] ?? []
    const filters = (row?.filters?.[column] ?? []).map(item => ({ ...item, run: () => apply(item.mode) }))
    const records = row?.items ?? []
    return [...cells, ...filters, ...(filters.length && records.length ? [{ type: 'separator' }] : []), ...records]
}
