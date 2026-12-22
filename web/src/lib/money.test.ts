import { test } from 'node:test'
import assert from 'node:assert/strict'
import { amount, asInput, euroText, money, parseMoney } from './money.ts'

test('mantiene cada € junto al importe sin cambiar cifras, texto ni puntuación de la API', () => {
  const reason = 'Espera a que baje de 1.299,95 € a 999,50 €. En Casa tienes 320 €.'
  const expected = 'Espera a que baje de 1.299,95\u00a0€ a 999,50\u00a0€. En Casa tienes 320\u00a0€.'
  assert.equal(euroText(reason), expected)
  assert.equal(euroText(expected), expected)
  assert.equal(euroText('De -20€ a 0\u202f€'), 'De -20\u00a0€ a 0\u00a0€')
  assert.equal(euroText('Precio actual (€)'), 'Precio actual (€)')
})

test('acepta euros con decimales en coma o punto y miles españoles', () => {
  for (const [text, expected] of [
    ['49,95', 4995], ['49.95', 4995], ['1.299,95', 129995],
    [' 0,1 ', 10], ['1.234.567,89', 123456789], ['1.299', 129900],
    ['00.05', 5], ['67', 6700], ['0', 0], ['0,29', 29],
  ] as const) assert.equal(parseMoney(text), expected, text)
})

test('rechaza agrupaciones erróneas, separadores ambiguos, céntimos de más y desbordamientos', () => {
  for (const text of ['', '1,', '1,234', '2.30,1', '0.005', '1.234.56', '1.234,555', '10€',
    '1e10', '-12', '1 1', '1+1', 'Infinity', '90071992547409,92']) {
    assert.equal(parseMoney(text), null, text)
  }
  assert.throws(() => amount('0', 'Precio'))
  assert.equal(amount('0,00', 'Reserva', true), 0)
})

test('presenta en es-ES y distingue precio desconocido, cero y saldo negativo', () => {
  assert.equal(money(null), '—')
  assert.equal(money(0), '0 €')
  assert.equal(money(23900), '239 €')
  assert.equal(money(129995), '1.299,95 €')
  assert.equal(money(-1990), '-19,90 €')
  assert.equal(asInput(null), '')
  for (const value of [0, 1, 10, 2900, 34999, 123456789]) {
    assert.equal(parseMoney(asInput(value)), value)
  }
})
