import type { Product } from './types.ts';

export interface Blip {
  product: Product;
  x: number;
  y: number;
}

export const RADIUS = 200;
/** Radio de la zona «cómpralo». */
export const CORE = 44;

/** Sectores en grados, en sentido horario desde arriba. */
export const SECTORS = {
  money: { from: 180, to: 300 },
  price: { from: 300, to: 420 },
  both: { from: 60, to: 180 },
} as const;

const sectorOf = (p: Product): keyof typeof SECTORS =>
  p.assessment.signal === 'wait_both' ? 'both' : p.assessment.signal === 'wait_money' || p.assessment.signal === 'money_unknown' ? 'money' : 'price';

export function polar(angle: number, radius: number): { x: number; y: number } {
  const radians = ((angle - 90) * Math.PI) / 180;
  return { x: Math.cos(radians) * radius, y: Math.sin(radians) * radius };
}

/** El ángulo dice qué falta; la distancia al centro, cuánto. */
export function placeBlips(products: Product[]): Blip[] {
  const buy = products.filter((p) => p.assessment.signal === 'buy');
  const blips: Blip[] = buy.map((product, i) => ({ product, ...polar((360 / buy.length) * i, buy.length === 1 ? 0 : CORE * 0.55) }));

  for (const [key, sector] of Object.entries(SECTORS)) {
    const members = products.filter((p) => p.assessment.signal !== 'buy' && sectorOf(p) === key);
    members.forEach((product, i) => {
      const angle = sector.from + ((i + 0.5) / members.length) * (sector.to - sector.from);
      const start = CORE + 18;
      blips.push({ product, ...polar(angle, start + Math.min(1, product.assessment.distance) * (RADIUS - start - 14)) });
    });
  }
  return blips;
}
