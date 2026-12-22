<script lang="ts">
  import { api } from '../lib/api.ts';
  import type { Session } from '../lib/types.ts';

  let { session, onchange, onlogout }: { session: Session; onchange: () => void; onlogout: () => void } = $props();
  let value = $state('');
  let error = $state('');
  let busy = $state(false);

  async function run(action: () => Promise<void>) {
    busy = true;
    error = '';
    try {
      await action();
      value = '';
      onchange();
    } catch (e) {
      error = (e as Error).message;
    } finally {
      busy = false;
    }
  }
</script>

{#if session.demo}
  <p>Estás en una demo con huchas y precios inventados. Se borra sola a las 24 horas.</p>
{:else if session.flowtConnected}
  <p>Flowt está conectado. El radar solo lee el saldo de tus huchas; no puede mover dinero.</p>
  <button class="btn" disabled={busy} onclick={() => run(api.disconnectFlowt)}>Desconectar Flowt</button>
{:else}
  <form onsubmit={(e) => { e.preventDefault(); void run(() => api.connectFlowt(value.trim())); }}>
    <p>Conecta Flowt para saber si te llega el dinero, además de si el precio es bueno.</p>
    <label class="field">
      <span>Token personal de Flowt</span>
      <input type="password" bind:value autocomplete="off" required />
      <span class="hint">Créalo en Aether con permiso de solo lectura. Se guarda cifrado.</span>
    </label>
    <button class="btn primary" disabled={busy}>Conectar</button>
  </form>
{/if}
{#if error}<p class="error" role="alert">{error}</p>{/if}
<button class="btn quiet out" onclick={onlogout}>{session.demo ? 'Salir de la demo' : 'Cerrar sesión'}</button>

<style>
  form { display: grid; gap: 14px; }
  .out { justify-self: start; }
</style>
