<script lang="ts">
  import BadgeCheck from '@lucide/svelte/icons/badge-check'
  import ChartNoAxesCombined from '@lucide/svelte/icons/chart-no-axes-combined'
  import CloudOff from '@lucide/svelte/icons/cloud-off'
  import Hourglass from '@lucide/svelte/icons/hourglass'
  import PackageX from '@lucide/svelte/icons/package-x'
  import PiggyBank from '@lucide/svelte/icons/piggy-bank'
  import TrendingDown from '@lucide/svelte/icons/trending-down'
  import type { Signal } from '../lib/types.ts'
  import { labels } from '../lib/products.ts'

  let { signal }: { signal: Signal } = $props()
  const icons = {
    buy: BadgeCheck, wait_price: TrendingDown, wait_money: PiggyBank,
    wait_both: ChartNoAxesCombined, learning: Hourglass, money_unknown: CloudOff, sold_out: PackageX,
  }
  let Icon = $derived(icons[signal])
</script>

<span data-signal={signal}><Icon />{labels[signal]}</span>

<style>
  span { display: inline-flex; gap: .53em; align-items: center; font-weight: 690; line-height: 1.2; color: var(--blue); }
  [data-signal="wait_money"], [data-signal="money_unknown"] { color: var(--rust); }
  [data-signal="learning"], [data-signal="sold_out"] { color: var(--muted); }
  [data-signal="wait_both"] { color: var(--ink); }
</style>
