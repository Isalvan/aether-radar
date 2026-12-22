<script lang="ts">
  import BadgePercent from '@lucide/svelte/icons/badge-percent'
  import CircleAlert from '@lucide/svelte/icons/circle-exclamation-point'
  import LoaderCircle from '@lucide/svelte/icons/loader-circle'
  import { euroText } from '../lib/money.ts'
  import type { Product } from '../lib/types.ts'
  import type { Radar } from '../lib/radar.svelte.ts'
  let { product, radar }: { product: Product, radar: Radar } = $props()
</script>

{#if product.assessment.doubtfulDiscount || product.lastError || radar.checking.includes(product.id) || radar.checkError[product.id]}
  <span class="warnings">
    {#if product.assessment.doubtfulDiscount}<span><BadgePercent />Rebaja dudosa</span>{/if}
    {#if product.lastError}<span><CircleAlert />{euroText(product.lastError)}</span>{/if}
    {#if radar.checking.includes(product.id)}
      <span><LoaderCircle class="spin" />Leyendo la tienda…</span>
    {:else if radar.checkError[product.id]}
      <span><CircleAlert />{radar.checkError[product.id]}</span>
    {/if}
  </span>
{/if}

<style>
  .warnings { display: flex; flex-wrap: wrap; gap: 5px 16px; margin-top: 8px; color: var(--warn-ink, var(--rust)); font-size: .9rem; font-weight: 650; }
  .warnings > span { display: inline-flex; align-items: flex-start; gap: .4em; }
  .warnings :global(svg) { margin-top: .1em; }
</style>
