import type { Signal } from './types.ts';

const whole = new Intl.NumberFormat('es-ES', { style: 'currency', currency: 'EUR', maximumFractionDigits: 0, useGrouping: 'always' });
const cents = new Intl.NumberFormat('es-ES', { style: 'currency', currency: 'EUR', useGrouping: 'always' });
const day = new Intl.DateTimeFormat('es-ES', { day: 'numeric', month: 'short' });

export const money = (minor: number) => (minor % 100 === 0 ? whole : cents).format(minor / 100);
export const date = (value: string | number | Date) => day.format(new Date(value));

/** «1.299,95», «1299.95» o «1299» → céntimos; null si no es un importe. */
export function parseMoney(text: string): number | null {
  const clean = text.replace(/[\s€]/g, '');
  const match = /^(\d{1,3}(?:[.,]\d{3})+|\d+)(?:[.,](\d{1,2}))?$/.exec(clean);
  if (!match) return null;
  const minor = Number(match[1]!.replace(/\D/g, '')) * 100 + Number((match[2] ?? '0').padEnd(2, '0'));
  return minor > 0 ? minor : null;
}

export const moneyInput = (minor: number | null) => (minor === null || minor === 0 ? '' : (minor / 100).toFixed(minor % 100 ? 2 : 0).replace('.', ','));

export function ago(value: string, now = Date.now()): string {
  const minutes = Math.round((now - Date.parse(value)) / 60000);
  if (minutes < 1) return 'ahora mismo';
  if (minutes < 60) return `hace ${minutes} min`;
  if (minutes < 1440) return `hace ${Math.round(minutes / 60)} h`;
  const days = Math.round(minutes / 1440);
  return days === 1 ? 'ayer' : `hace ${days} días`;
}

export const signalLabel: Record<Signal, string> = {
  buy: 'Cómpralo',
  wait_price: 'Falta precio',
  wait_money: 'Falta dinero',
  wait_both: 'Faltan precio y dinero',
  learning: 'Aprendiendo',
  money_unknown: 'Sin datos de Flowt',
};
