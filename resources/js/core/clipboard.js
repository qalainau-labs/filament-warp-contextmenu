// 自動生成: Warp monorepo の shared/js/clipboard.js から bin/sync-shared でコピーしたもの。直すときは shared/ のほうを直す。
/**
 * タブ区切りの文字（Excel・Google スプレッドシートのコピー）を行と列に分ける。"…" で囲んだ値は改行やタブを含められる（"" は " 1 つ）。
 * formatTsv() が式にならないよう付けた ' は外す（自分の表からコピーして貼り直すと、元の値に戻る）。
 *
 * @returns {string[][]}
 */
export function parseTsv(text) {
    const rows = []
    let row = []
    let value = ''
    let quoted = false
    let index = 0
    text = String(text ?? '').replace(/\r\n?/g, '\n')

    while (index < text.length) {
        const char = text[index]

        if (quoted) {
            if (char === '"' && text[index + 1] === '"') {
                value += '"'
                index += 2

                continue
            }

            if (char === '"') {
                quoted = false
            } else {
                value += char
            }
        } else if (char === '"' && value === '') {
            quoted = true
        } else if (char === '\t') {
            row.push(value)
            value = ''
        } else if (char === '\n') {
            row.push(value)
            rows.push(row)
            row = []
            value = ''
        } else {
            value += char
        }

        index++
    }

    // 最後の改行（表計算ソフトのコピーは行末に改行が付く）の後ろは行にしない
    if (value !== '' || row.length) {
        row.push(value)
        rows.push(row)
    }

    return rows.map((cells) => cells.map(unguardCell))
}

/**
 * 表をタブ区切りの文字にする（Excel や Google スプレッドシートに貼り付けられる形）。
 * タブ・改行（\r だけのものも）・" を含む値は "…" で囲む。null と undefined は空にする。
 * 表計算ソフトが式として動かす値は、先頭に ' を付けて文字にする（guardCell）。
 *
 * @param {Array<Array<*>>} rows
 */
export function formatTsv(rows) {
    const escape = (value) => (/[\t\n\r"]/.test(value) ? `"${value.replace(/"/g, '""')}"` : value)

    return rows.map((row) => row.map((value) => escape(guardCell(value))).join('\t')).join('\n')
}

// 書き出しの CSV（php/Export/CsvWriter.php）と同じ判定：前の空白・見えない文字を飛ばした最初の文字が = + - @（全角も）か、タブ・改行で始まる
const FORMULA = /^(?:[\t\r\n]|[\s\u3000\uFEFF\u200B-\u200D\u2060]*[=+\-@＝＋－＠])/
// 画面の書式のままの数と電話番号（-1,234.50・-¥500・+5%・+81 90-1234-5678）。数字と記号だけなので式としては動かない
const AMOUNT = /^\s*[+-][\d\s.,()/%\p{Sc}'’-]*$/u

function runsAsFormula(text) {
    return FORMULA.test(text) && !AMOUNT.test(text) && !(text.trim() !== '' && Number.isFinite(Number(text)))
}

/**
 * 表計算ソフトに貼ったとき式として動く値の先頭に ' を付ける。初めから ' で始まる値（'=1）にも付け、unguardCell() で元に戻せるようにする。
 */
export function guardCell(value) {
    const text = String(value ?? '')

    return typeof value !== 'number' && runsAsFormula(text.replace(/^'+/, '')) ? `'${text}` : text
}

export function unguardCell(text) {
    return text.startsWith("'") && runsAsFormula(text.replace(/^'+/, '')) ? text.slice(1) : text
}
