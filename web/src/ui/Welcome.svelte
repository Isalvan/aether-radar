<script lang="ts">
  import { api, ApiError, token } from '../lib/api.ts';
  import type { Product, Signal } from '../lib/types.ts';
  import Radar from './Radar.svelte';

  let { notice = '', onenter }: { notice?: string; onenter: () => void } = $props();
  let value = $state('');
  let error = $state('');
  let busy = $state(false);

  const sample = (id: string, name: string, currentPriceMinor: number, signal: Signal, distance: number) =>
    ({ id, name, currentPriceMinor, assessment: { signal, distance } }) as Product;
  const products = [
    sample('1', 'Auriculares', 27900, 'buy', 0),
    sample('2', 'Monitor', 27900, 'wait_price', 0.25),
    sample('3', 'Cafetera', 23900, 'wait_money', 0.4),
    sample('4', 'Bici de gravel', 124900, 'wait_both', 0.75),
    sample('5', 'Teclado', 10900, 'learning', 1),
  ];

  async function demo() {
    busy = true;
    error = '';
    try {
      token.set((await api.demo()).token!);
      onenter();
    } catch (e) {
      error = (e as Error).message;
    } finally {
      busy = false;
    }
  }

  async function login(event: SubmitEvent) {
    event.preventDefault();
    busy = true;
    error = '';
    token.set(value.trim());
    try {
      await api.me();
      onenter();
    } catch (e) {
      token.clear();
      error = e instanceof ApiError && e.status === 401 ? 'Ese token no vale.' : (e as Error).message;
    } finally {
      busy = false;
    }
  }
</script>

<main>
  <div class="copy">
    <p class="brand">Aether Radar</p>
    <h1>Lo quieres. ¿Lo compras ya?</h1>
    <p class="lead">El radar vigila el precio, comprueba si la rebaja es de verdad y mira en Flowt si te llega. Cuando algo llega al centro, es el momento.</p>
    {#if notice}<p class="error" role="status">{notice}</p>{/if}
    <button class="btn buy" disabled={busy} onclick={demo}>Probar la demo</button>
    <p class="hint">Sin registro y con datos inventados.</p>
    {#if error}<p class="error" role="alert">{error}</p>{/if}
    <details>
      <summary>Tengo una cuenta</summary>
      <form onsubmit={login}>
        <label class="field"><span>Token</span><input type="password" bind:value required autocomplete="current-password" /></label>
        <button class="btn" disabled={busy}>Entrar</button>
      </form>
    </details>
  </div>
  <div class="plot" inert><Radar {products} /></div>
</main>

<style>
  main { min-height: 100dvh; max-width: 1180px; margin: auto; padding: 32px 24px; display: grid; gap: 40px; align-items: center; grid-template-columns: minmax(0, 1fr) minmax(0, 1.1fr); }
  .copy { display: grid; gap: 16px; justify-items: start; }
  .brand { font-weight: 680; font-stretch: 112%; }
  h1 { font-size: clamp(2.3rem, 5vw, 3.7rem); font-stretch: 118%; }
  .lead { font-size: 1.12rem; max-width: 46ch; color: var(--ink-2); }
  .buy { min-height: 50px; padding: 0 24px; font-size: 1.05rem; }
  .hint { margin-top: -8px; }
  summary { cursor: pointer; padding: 8px 0; font-weight: 600; }
  form { display: grid; gap: 12px; width: min(320px, 100%); padding-top: 6px; }
  @media (max-width: 820px) {
    main { grid-template-columns: minmax(0, 1fr); gap: 28px; padding: 24px 18px 40px; }
    .plot { max-width: 440px; width: 100%; margin: auto; }
  }
</style>
