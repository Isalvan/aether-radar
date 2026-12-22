<script lang="ts">
  import Moon from '@lucide/svelte/icons/moon'
  import Sun from '@lucide/svelte/icons/sun'
  import { theme } from '../lib/theme.svelte.ts'

  let { full = false }: { full?: boolean } = $props()
  let label = $derived(theme.dark ? 'Cambiar a modo claro' : 'Cambiar a modo noche')
</script>

<button class={full ? 'button' : 'icon'} aria-label={full ? undefined : label} title={full ? undefined : label}
  onclick={event => theme.toggle(event.currentTarget)}>
  {#key theme.dark}<span class="spark">{#if theme.dark}<Sun />{:else}<Moon />{/if}</span>{/key}{#if full}{label}{/if}
</button>

<style>
  .icon { width: 44px; flex: none; display: grid; place-items: center; border-radius: 50%; color: var(--muted); font-size: 1.1rem; }
  .spark { display: grid; animation: rise .5s cubic-bezier(.3, 1.5, .5, 1); }
  @keyframes rise { from { transform: rotate(-120deg) scale(.3); } }
  @media (hover: hover) { .icon:hover { color: var(--blue); background: var(--tint); } }
  @media (max-width: 385px) { .icon { display: none; } }
</style>
