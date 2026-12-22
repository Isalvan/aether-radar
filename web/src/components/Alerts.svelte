<script lang="ts">
  import CheckCheck from '@lucide/svelte/icons/check-check'
  import ChevronRight from '@lucide/svelte/icons/chevron-right'
  import type { Radar } from '../lib/radar.svelte.ts'
  import { message } from '../lib/api.ts'
  import { euroText } from '../lib/money.ts'
  import { ago, date } from '../lib/products.ts'
  import { detailLink } from '../lib/routes.ts'
  import Lookout from './Lookout.svelte'
  import type { Alert } from '../lib/types.ts'

  let { radar }: { radar: Radar } = $props()
  let saving = $state(false)
  let error = $state('')

  async function mark() {
    if (saving) return
    saving = true
    error = ''
    try {
      await radar.client.markRead()
      await radar.loadAlerts()
    } catch (e) { error = message(e) }
    finally { saving = false }
  }
</script>

<div class="narrow">
  <div class="row">
    <h1>Avisos</h1>
    {#if radar.unread}
      <button class="link" disabled={saving} onclick={mark}><CheckCheck />{saving ? 'Marcando…' : 'Marcar todos como leídos'}</button>
    {/if}
  </div>
  {#if error}<p class="error" role="alert">{error}</p>{/if}
  {#if radar.alertError}
    <div class="row notice" role="alert">
      {radar.alertError}<button class="link" disabled={radar.alertLoading} onclick={() => radar.loadAlerts()}>Reintentar</button>
    </div>
  {/if}
  {#if radar.alerts.length}
    <ul class="block">
      {#each radar.alerts as item (item.id)}
        <li>
          {#if item.product}
            <a href={detailLink(item.product.id)}>{@render content(item)}<ChevronRight /></a>
          {:else}
            <div class="orphan">{@render content(item)}</div>
          {/if}
        </li>
      {/each}
    </ul>
  {:else if radar.alertLoading}
    <p class="loading" role="status">Cargando avisos…</p>
  {:else if !radar.alertError}
    <div class="empty"><div class="mascot"><Lookout peek pose="rest" /></div><h2>Aún no hay avisos</h2><p>Aquí te avisaremos cuando sea buen momento para comprar.</p></div>
  {/if}
</div>

{#snippet content(item: Alert)}
  <div>
    <div class="meta">
      {#if !item.readAt}<strong>Sin leer</strong>{/if}
      <time datetime={item.createdAt} title={date(item.createdAt, 'time')}>{ago(item.createdAt)}</time>
    </div>
    {#if item.product}<h2>{euroText(item.product.name)}</h2>{/if}
    <p>{euroText(item.message)}</p>
  </div>
{/snippet}

<style>
  .narrow { margin-inline: auto; }
  .mascot { width: min(190px, 55%); }
  ul { list-style: none; padding: 0; border-top: 1.5px solid var(--ink); }
  li { border-bottom: 1px solid var(--line); }
  a, .orphan { display: flex; justify-content: space-between; gap: 20px; align-items: center; padding-block: 26px; }
  .meta { display: flex; flex-wrap: wrap; align-items: center; gap: 10px 18px; font-size: .91rem; margin-bottom: 9px; color: var(--muted); }
  strong { color: var(--blue); }
  strong::before { content: ''; display: inline-block; margin-right: 7px; width: 10px; height: 10px; background: var(--orange); border-radius: 50%; }
  h2 { font-size: clamp(1.35rem, 3vw, 1.72rem); margin-bottom: 7px; }
  a:hover h2 { color: var(--blue); }
  .error, .notice { margin-top: 22px; }
</style>
