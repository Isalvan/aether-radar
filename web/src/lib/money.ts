const euros = (digits: number) => new Intl.NumberFormat('es-ES', {
  style: 'currency', currency: 'EUR', useGrouping: 'always',
  minimumFractionDigits: digits, maximumFractionDigits: digits,
})
const whole = euros(0)
const fractional = euros(2)

// Mantiene el importe y su símbolo juntos también en las frases del servidor.
export function euroText(text: string) {
  return text.replace(/(\d)[\t \u00a0\u202f]*€/g, '$1\u00a0€')
}

export function money(minor: number | null) {
  if (minor === null) return '—'
  return euroText((minor % 100 ? fractional : whole).format(minor / 100))
}

export function asInput(minor: number | null) {
  return minor === null ? '' : (minor / 100).toFixed(2).replace('.', ',').replace(/,00$/, '')
}

// Una única separación de tres cifras se interpreta como miles en español.
export function parseMoney(input: string): number | null {
  const clean = input.trim()
  const grouped = /^([1-9]\d{0,2}(?:\.\d{3})+)(?:,(\d{1,2}))?$/
  const simple = /^(\d+)(?:[,.](\d{1,2}))?$/
  const match = clean.match(grouped) ?? clean.match(simple)
  if (!match?.[1]) return null
  const cents = Number(match[1].replaceAll('.', '') + (match[2] ?? '').padEnd(2, '0'))
  return Number.isSafeInteger(cents) ? cents : null
}

export function amount(input: string, label: string, allowZero = false) {
  const value = parseMoney(input)
  if (value === null || (!allowZero && value === 0)) {
    throw new Error(`${label} debe ser ${allowZero ? 'cero o un importe positivo' : 'un importe positivo'}. Por ejemplo, 49,95 €.`)
  }
  return value
}
