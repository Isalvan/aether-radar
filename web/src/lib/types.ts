export type Signal = 'buy' | 'wait_price' | 'wait_money' | 'wait_both' | 'learning' | 'money_unknown';

export interface Assessment {
  signal: Signal;
  reason: string;
  distance: number;
  historyDays: number;
  goalPriceMinor: number | null;
  lowestMinor: number | null;
  medianMinor: number | null;
  claimedOriginalMinor: number | null;
  referenceMinor: number | null;
  doubtfulDiscount: boolean;
  walletName: string | null;
  availableMinor: number | null;
  missingMinor: number | null;
}

export interface Product {
  id: string;
  name: string;
  url: string | null;
  store: string | null;
  imageUrl: string | null;
  status: 'watching' | 'ready' | 'bought' | 'discarded';
  targetPriceMinor: number | null;
  walletId: string | null;
  reserveMinor: number;
  currentPriceMinor: number | null;
  boughtPriceMinor: number | null;
  closedAt: string | null;
  createdAt: string;
  lastCheckedAt: string | null;
  lastError: string | null;
  assessment: Assessment;
}

export interface Reading {
  priceMinor: number;
  claimedOriginalMinor: number | null;
  source: 'shop' | 'manual' | 'demo';
  observedAt: string;
}

export interface Wallet {
  id: string;
  name: string;
  balanceMinor: number;
}

export interface Alert {
  id: string;
  message: string;
  priceMinor: number;
  createdAt: string;
  readAt: string | null;
  product: { id: string; name: string };
}

export interface Session {
  name: string;
  demo: boolean;
  flowtConnected: boolean;
  expiresAt: string | null;
  token: string | null;
}
