import { test } from 'node:test'
import assert from 'node:assert/strict'
import { priceOrigin } from './products.ts'
import type { Product } from './types.ts'

const origin = (priceSource: string | null, priceShop: string | null) => priceOrigin({ priceSource, priceShop } as unknown as Product)

test('RADAR-PRECIO-3: un precio de idealo dice la tienda y «según idealo»', () => {
  assert.equal(origin('idealo', 'MediaMarkt'), 'MediaMarkt · según idealo')
  assert.equal(origin('idealo', 'PcComponentes'), 'PcComponentes · según idealo')
})

test('RADAR-PRECIO-3: los demás precios no mencionan idealo', () => {
  for (const source of ['shop', 'manual', null]) assert.equal(origin(source, null), null)
})
