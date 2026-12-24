export interface Session {
  name: string
  flowtConnected: boolean
  demo?: true
}

export interface Config {
  authMode: 'aether' | 'token'
  publicUrl: string
  aetherApiUrl: string
  aetherHubUrl: string
  aetherXsrfCookie: string
  sentryDsn?: string
  release?: string
  idealo?: boolean
}

export type Signal = 'buy' | 'wait_price' | 'wait_money' | 'wait_both' | 'learning' | 'money_unknown' | 'sold_out'

export interface Assessment {
  signal: Signal
  reason: string
  distance: number
  historyDays: number
  goalPriceMinor: number | null
  lowestMinor: number | null
  medianMinor: number | null
  claimedOriginalMinor: number | null
  referenceMinor: number | null
  doubtfulDiscount: boolean
  walletName: string | null
  availableMinor: number | null
  missingMinor: number | null
}

export interface Product {
  id: string
  status: 'watching' | 'ready' | 'bought' | 'discarded'
  name: string
  url: string | null
  store: string | null
  imageUrl: string | null
  targetPriceMinor: number | null
  walletId: string | null
  reserveMinor: number
  currentPriceMinor: number | null
  boughtPriceMinor: number | null
  createdAt: string
  closedAt: string | null
  lastCheckedAt: string | null
  lastError: string | null
  idealoRef?: string | null
  priceSource?: 'shop' | 'manual' | 'idealo' | 'demo' | null
  priceShop?: string | null
  assessment: Assessment
}

export type ProductPatch = Partial<Pick<Product, 'name' | 'targetPriceMinor' | 'walletId' | 'reserveMinor' | 'idealoRef'>>
export type NewProduct = ({ url: string } | { name: string, priceMinor: number } | { name: string, idealoRef: string }) & {
  idealoRef?: string
  targetPriceMinor?: number
  walletId?: string
  reserveMinor?: number
}

export interface Reading {
  priceMinor: number
  claimedOriginalMinor: number | null
  source: 'shop' | 'manual' | 'idealo' | 'demo'
  observedAt: string
}

export interface Wallet {
  id: string
  name: string
  balanceMinor: number
}

export interface Alert {
  id: string
  readAt: string | null
  product: Pick<Product, 'id' | 'name'> | null
  message: string
  priceMinor: number
  createdAt: string
}
