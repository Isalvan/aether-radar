import assert from 'node:assert/strict';
import { test } from 'node:test';
import { moneyInput, parseMoney } from './format.ts';
import { CORE, placeBlips, RADIUS } from './plot.ts';
import type { Product, Signal } from './types.ts';

test('entiende importes escritos a la española y a la inglesa', () => {
  assert.equal(parseMoney('1.299,95 €'), 129995);
  assert.equal(parseMoney('1299.9'), 129990);
  assert.equal(parseMoney('1.299'), 129900);
  assert.equal(parseMoney('45'), 4500);
  for (const bad of ['', '0', 'abc', '1,2,3', '-5']) assert.equal(parseMoney(bad), null);
});

test('un importe sobrevive a pasar por el formulario', () => {
  for (const minor of [1, 99, 100, 19990, 129995, 1000000]) assert.equal(parseMoney(moneyInput(minor)), minor);
});

const product = (signal: Signal, distance: number) => ({ id: signal + distance, assessment: { signal, distance } }) as Product;

test('solo lo que se puede comprar entra en el centro', () => {
  const blips = placeBlips([product('buy', 0), product('buy', 0.1), product('wait_price', 0), product('wait_money', 1), product('wait_both', 0.5), product('learning', 1)]);
  assert.equal(blips.length, 6);
  for (const { product: p, x, y } of blips) {
    const radius = Math.hypot(x, y);
    if (p.assessment.signal === 'buy') assert.ok(radius < CORE);
    else assert.ok(radius > CORE && radius < RADIUS);
  }
});

test('la falta de dinero queda a la izquierda y la de precio arriba a la derecha', () => {
  const [money] = placeBlips([product('wait_money', 0.8)]);
  const [price] = placeBlips([product('wait_price', 0.8)]);
  assert.ok(money!.x < 0);
  assert.ok(price!.y < 0);
});
