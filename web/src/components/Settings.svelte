<script lang="ts">
  import LogOut from '@lucide/svelte/icons/log-out'
  import type { Radar } from '../lib/radar.svelte.ts'
  import { message } from '../lib/api.ts'
  import { euroText, money } from '../lib/money.ts'
  import Dialog from './Dialog.svelte'
  import Pig from './Pig.svelte'
  import ThemeToggle from './ThemeToggle.svelte'

  let { radar, logout }: { radar: Radar, logout: () => Promise<void> } = $props()
  let token = $state('')
  let issue = $state('')
  let pending = $state(false)
  let confirm = $state(false)
  let status = $state('')
  let leaving = $state(false)
  let leaveError = $state('')

  async function leave() {
    if (leaving) return
    leaving = true
    leaveError = ''
    try { await logout() } catch (e) { leaveError = message(e) }
    finally { leaving = false }
  }

  async function retry() {
    if (pending) return
    pending = true
    issue = ''
    try {
      await radar.retryFlowt()
      if (!radar.me.flowtConnected) issue = 'Todavía no se puede.'
    } catch (e) { issue = message(e) }
    finally { pending = false }
  }

  async function change(event: SubmitEvent) {
    event.preventDefault()
    if (pending) return
    issue = ''
    status = ''
    if (!confirm && !token.trim()) {
      issue = 'Escribe tu token de solo lectura de Flowt.'
      return
    }
    pending = true
    try {
      await radar.setConnection(confirm ? null : token.trim())
      status = confirm ? 'Flowt desconectado.' : 'Flowt conectado.'
      confirm = false
      token = ''
    } catch (e) { issue = message(e) }
    finally { pending = false }
  }
  function cancel() {
    confirm = false
    issue = ''
  }
</script>

<div class="narrow">
  <h1>Ajustes</h1>
  <section class="block">
    <h2><span class="pig"><Pig /></span>Flowt</h2>
    <p>El radar solo consulta el saldo de tus huchas. No puede mover dinero.</p>
    {#if status}<p class="feedback" role="status">{status}</p>{/if}
    {#if radar.me.demo}
      <p class="hint">Las huchas de la demo son ficticias. Al entrar con tu cuenta salen las tuyas.</p>
    {/if}
    {#if radar.me.flowtConnected}
      {#if radar.walletError}
        <div class="notice row" role="alert">{radar.walletError}<button class="link" onclick={() => radar.loadWallets()}>Reintentar</button></div>
      {:else if radar.walletLoading}
        <p role="status">Cargando huchas…</p>
      {:else if radar.wallets.length}
        <dl>
          {#each radar.wallets as wallet (wallet.id)}
            <div>
              <dt>{euroText(wallet.name)}</dt>
              <dd class="price">{money(wallet.balanceMinor)}</dd>
            </div>
          {/each}
        </dl>
      {:else}
        <p class="hint">Flowt está conectado. Aún no hay huchas.</p>
      {/if}
      {#if radar.connection}
        <button class="button" onclick={() => confirm = true}>Desconectar Flowt</button>
      {/if}
    {:else if radar.connection}
      <form onsubmit={change}>
        <label>Token de solo lectura de Flowt
          <input type="password" bind:value={token} autocomplete="off" disabled={pending} />
        </label>
        {#if issue}<p class="error" role="alert">{issue}</p>{/if}
        <button class="button primary" disabled={pending}>{pending ? 'Conectando…' : 'Conectar Flowt'}</button>
      </form>
    {:else}
      <p class="hint">Flowt no está conectado. El radar lo hace solo en cuanto tu cuenta de Aether puede usar Flowt.</p>
      {#if issue}<p class="error" role="alert">{issue}</p>{/if}
      <button class="button" disabled={pending} onclick={retry}>{pending ? 'Probando…' : 'Volver a probar'}</button>
    {/if}
  </section>
  <section class="preference">
    <h2>Apariencia</h2>
    <ThemeToggle full />
  </section>
  <section class="preference">
    <h2>Sesión</h2>
    <p>{euroText(radar.me.name)}</p>
    {#if !radar.me.demo && !radar.connection}<p class="hint">Al cerrarla sales de todas las apps de Aether.</p>{/if}
    {#if leaveError}<p class="error" role="alert">{leaveError}</p>{/if}
    <button class="link danger" disabled={leaving} onclick={leave}><LogOut />{leaving ? 'Cerrando sesión…' : 'Cerrar sesión'}</button>
  </section>
</div>

{#if confirm}
  <Dialog title="¿Desconectar Flowt?" close={cancel} busy={pending}>
    <form onsubmit={change}>
      <p>El radar seguirá vigilando los precios, pero no podrá consultar el saldo de tus huchas.</p>
      {#if issue}<p class="error" role="alert">{issue}</p>{/if}
      <div class="actions">
        <button class="button primary" disabled={pending}>{pending ? 'Desconectando…' : 'Desconectar Flowt'}</button>
        <button type="button" class="link" onclick={cancel} disabled={pending}>Cancelar</button>
      </div>
    </form>
  </Dialog>
{/if}

<style>
  .narrow { margin-inline: auto; }
  section { border-top: 1.5px solid var(--ink); padding-block: clamp(22px, 3vw, 30px); display: grid; gap: 12px; }
  section:last-child { padding-bottom: 0; }
  h2 { display: flex; align-items: center; gap: 10px; font-size: clamp(1.5rem, 2.4vw, 1.8rem); }
  .pig { flex: none; width: 1.75em; }
  .feedback { color: var(--blue); }
  form { margin-top: 12px; }
  button { justify-self: start; }
  dl > div { display: flex; flex-wrap: wrap; align-items: baseline; gap: 4px 14px; padding-block: 11px; }
  dl > div + div { border-top: 1px solid var(--line); }
  dd { margin-left: auto; text-align: right; font-weight: 720; }
  @media (min-width: 560px) {
    .preference { grid-template-columns: 1fr auto; align-items: center; }
    .preference p { grid-column: 1 / -1; }
    .preference button { grid-area: 1 / 2; }
  }
</style>
