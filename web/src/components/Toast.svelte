<script lang="ts">
  import { fly } from 'svelte/transition'
  import Check from '@lucide/svelte/icons/check'
  import { ms } from '../lib/motion.ts'
  import type { Radar } from '../lib/radar.svelte.ts'

  let { radar }: { radar: Radar } = $props()

  $effect(() => {
    if (!radar.toast) return
    const timer = setTimeout(() => radar.toast = null, 3200)
    return () => clearTimeout(timer)
  })
</script>

<div class="place" role="status">
  {#if radar.toast}
    {#key radar.toast}
      <p in:fly={{ y: 18, duration: ms(220) }} out:fly={{ y: 8, duration: ms(140) }}><Check />{radar.toast.text}</p>
    {/key}
  {/if}
</div>

<style>
  .place {
    position: fixed; z-index: 5; inset: auto 16px 28px; display: grid; justify-items: center;
    pointer-events: none;
  }
  p {
    grid-area: 1 / 1; display: flex; align-items: center; gap: 10px;
    background: var(--ink); color: var(--paper); font-weight: 620;
    padding: 12px 20px 12px 16px; border-radius: 14px; max-width: 46ch;
  }
  p :global(svg) { color: var(--orange); stroke-width: 3; }
  @media (prefers-color-scheme: dark) { p :global(svg) { color: #943817; } }
  @media (max-width: 900px) { .place { bottom: calc(82px + env(safe-area-inset-bottom)); } }
</style>
