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
    const isOpen = value !== '' || row.length > 0

    if (isOpen) {
        row.push(value)
        rows.push(row)
    }

    const isSingle = isOpen && rows.length === 1 && row.length === 1

    return rows.map((cells) => cells.map((cell) => unguardCell(cell, isSingle)))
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
    const isSingle = rows.length === 1 && rows[0].length === 1
    const text = rows.map((row) => row.map((value) => escape(guardCell(value, isSingle))).join('\t')).join('\n')

    // 1 列で最後の行が空のときは、最後の改行を「行の終わり」と読まれて空の行が消えるので、もう 1 つ付ける
    return rows.length > 1 && rows.at(-1).length === 1 && String(rows.at(-1)[0] ?? '') === '' ? `${text}\n` : text
}

// 書き出しの CSV（php/Export/CsvWriter.php）と同じ判定：前の空白・見えない文字を飛ばした最初の文字が = + - @（全角も）か、タブ・改行で始まる
const FORMULA = /^(?:[\t\r\n]|[\s\u3000\uFEFF\u200B-\u200D\u2060]*[=+\-@＝＋－＠])/
// 画面の書式のままの数と電話番号（-1,234.50・-¥500・+5%・+81 90-1234-5678）。数字と記号だけなので式としては動かない
const AMOUNT = /^\s*[+-][\d\s.,()/%\p{Sc}'’-]*$/u
// 通貨の文字・単位・時刻・ほかの文字の数字の付いた数（-R$ 5・-5 zł・-123万・-12:30・-٥）。通貨の文字は、記号か空白で数と分かれているものだけ
// （-A1 はセルの参照）。あとに付けてよいのは、短い単位・カタカナや漢字の単位と括弧の中の言葉（円（税込））・電話の内線・もう 1 つの数（-10〜-5）。
// + * | ! と、英字のすぐあとの括弧は入らないので、関数やほかのプログラムを呼ぶ式にはならない
const AMOUNT_WITH_UNIT = new RegExp(
    '^\\s*[+\\-＋－]\\s*(?:\\p{L}{0,3}\\p{Sc}\\s*|\\p{L}{1,4}\\.?\\s+)?' // 符号と、前の通貨
    + '\\p{Nd}(?:[\\p{Nd}\\s.,:/()%\'’٬٫~〜～–\\-\\u200E\\u200F\\u061C]*[\\p{Nd}%)])?(?:[.,][-–])?' // 数（範囲も）と、5,- のような書き方
    + '(?:[\\p{L}\\p{M}\\p{Sc}\\s.°²³/%\\u200E\\u200F\\u061C]{0,10}|[\\p{Lo}\\p{M}\\p{Sc}\\s]{0,6}[（(][\\p{L}\\p{M}\\s]{1,12}[)）]|\\s*(?:ext\\.?|x|内線)\\s*\\p{Nd}{1,8})$', // 単位・括弧・内線
    'iu',
)
// 1 つのセルだけのコピーは、表計算ソフトより普通の入力欄・メールに貼ることが多く、' が残ると値が変わる。+ と - で始まる文字
// （「- メモ」「+ 山田」）はそのままにし、式としてしか書かない = と @ だけを守る。書き出しのファイルは必ず表計算ソフトで開くので、全部守る
const SINGLE_FORMULA = /^[\s\u3000\uFEFF\u200B-\u200D\u2060]*[=@＝＠]/

function runsAsFormula(text, isSingle) {
    if (isSingle) {
        return SINGLE_FORMULA.test(text)
    }

    return FORMULA.test(text) && !AMOUNT.test(text) && !AMOUNT_WITH_UNIT.test(text) && !(text.trim() !== '' && Number.isFinite(Number(text)))
}

/**
 * 表計算ソフトに貼ったとき式として動く値の先頭に ' を付ける。初めから ' で始まる値（'=1）にも付け、unguardCell() で元に戻せるようにする。
 *
 * @param {boolean} isSingle 1 つのセルだけのコピーか
 */
export function guardCell(value, isSingle = false) {
    const text = String(value ?? '')

    return typeof value !== 'number' && runsAsFormula(text.replace(/^'+/, ''), isSingle) ? `'${text}` : text
}

export function unguardCell(text, isSingle = false) {
    return text.startsWith("'") && runsAsFormula(text.replace(/^'+/, ''), isSingle) ? text.slice(1) : text
}

/**
 * 表のセルでない 1 つの値（詳細画面の項目・入力欄）のコピー。表計算ソフトに貼ると、改行とタブで分かれたどれかのセルが式になるときだけ、formatTsv() の形
 * （先頭の ' と、"…" の囲み）にする。住所のような普通の値は、メールにそのまま貼れるよう変えない。
 */
export function safeText(value) {
    const text = String(value ?? '')

    return text.split(/[\t\r\n]/).some((part) => SINGLE_FORMULA.test(part.replace(/^"/, ''))) ? formatTsv([[text]]) : text
}

/**
 * 1 つの値を普通の入力欄へ貼るときに、コピーで付けた ' を外す。外すものが無ければ何もしない（ブラウザの貼り付けのまま）。
 *
 * @returns {boolean} 自分で貼ったか
 */
export function pasteUnguarded(event) {
    const input = event.target
    const text = event.clipboardData?.getData('text/plain') ?? ''
    const value = parseTsv(text)[0]?.[0] ?? ''

    if (guardCell(value, true) === value || formatTsv([[value]]) !== text || input.disabled || input.readOnly) {
        return false
    }

    event.preventDefault()

    // execCommand なら、ブラウザの「元に戻す」で戻せて input イベントも出る
    if (!document.execCommand?.('insertText', false, value)) {
        input.setRangeText(value, input.selectionStart ?? 0, input.selectionEnd ?? input.value.length, 'end')
        input.dispatchEvent(new Event('input', { bubbles: true }))
    }

    return true
}
