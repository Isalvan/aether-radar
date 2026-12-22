<script lang="ts">
  import { onMount } from 'svelte';
  import { api, ApiError, token } from './lib/api.ts';
  import { ago, money, signalLabel } from './lib/format.ts';
  import type { Alert, Product, Session, Signal, Wallet } from './lib/types.ts';
  import Detail from './ui/Detail.svelte';
  import Dialog from './ui/Dialog.svelte';
  import ProductForm from './ui/ProductForm.svelte';
  import Radar from './ui/Radar.svelte';
  import Settings from './ui/Settings.svelte';
  import Welcome from './ui/Welcome.svelte';

  let session = $state<Session | null>(null);
  let products = $state<Product[]>([]);
  let wallets = $state<Wallet[]>([]);
  let alerts = $state<Alert[]>([]);
  let loading = $state(token.get() !== null);
  let error = $state('');
  let walletError = $state('');
  let notice = $state('');
  let dialog = $state<'add' | 'settings' | 'alerts' | null>(null);
  let route = $state(location.hash);

  const selectedId = $derived(/^#\/p\/([\w-]+)$/.exec(route)?.[1] ?? null);
  const selected = $derived(products.find((p) => p.id === selectedId) ?? null);
  const order: Signal[] = ['buy', 'money_unknown', 'wait_money', 'wait_price', 'wait_both', 'learning'];
  const tracked = $derived(
    products
      .filter((p) => p.status === 'watching' || p.status === 'ready')
      .sort((a, b) => order.indexOf(a.assessment.signal) - order.indexOf(b.assessment.signal) || a.assessment.distance - b.assessment.distance),
  );
  const closed = $derived(products.filter((p) => p.closedAt !== null).sort((a, b) => b.closedAt!.localeCompare(a.closedAt!)));
  const notSpent = $derived(closed.reduce((sum, p) => sum + (p.status === 'discarded' ? (p.currentPriceMinor ?? 0) : 0), 0));
  const ready = $derived(tracked.filter((p) => p.assessment.signal === 'buy').length);
  const unread = $derived(alerts.filter((a) => a.readAt === null).length);
  const headline = $derived(
    tracked.length === 0 ? 'El radar está vacío' : ready === 0 ? 'Hoy no toca comprar nada' : ready === 1 ? 'Hay una cosa que puedes comprar' : `Hay ${ready} cosas que puedes comprar`,
  );

  function leave(message = '') {
    token.clear();
    session = null;
    products = [];
    wallets = [];
    alerts = [];
    dialog = null;
    notice = message;
    location.hash = '';
  }

  async function load() {
    if (!token.get()) return;
    try {
      [session, products, alerts] = await Promise.all([api.me(), api.products(), api.alerts()]);
      error = '';
    } catch (e) {
      if (e instanceof ApiError && e.status === 401) leave('Tu sesión ha caducado. Vuelve a entrar.');
      else error = (e as Error).message;
    } finally {
      loading = false;
    }
    if (!session) return;
    try {
      wallets = await api.wallets();
      walletError = '';
    } catch (e) {
      wallets = [];
      walletError = (e as Error).message;
    }
  }

  function enter() {
    loading = true;
    notice = '';
    void load();
  }

  function put(product: Product) {
    const known = products.some((p) => p.id === product.id);
    products = known ? products.map((p) => (p.id === product.id ? product : p)) : [...products, product];
    if (product.url) followUp();
  }

  function removed(id: string) {
    location.hash = '/';
    route = '#/';
    products = products.filter((p) => p.id !== id);
  }

  let timers: ReturnType<typeof setTimeout>[] = [];
  /** La lectura de la tienda va en segundo plano: se vuelve a mirar un par de veces. */
  function followUp() {
    timers.forEach(clearTimeout);
    timers = [2500, 7000, 20000].map((ms) => setTimeout(load, ms));
  }

  async function openAlerts() {
    dialog = 'alerts';
    if (unread) await api.readAlerts().catch(() => undefined);
  }
  function closeAlerts() {
    dialog = null;
    alerts = alerts.map((a) => ({ ...a, readAt: a.readAt ?? new Date().toISOString() }));
  }

  onMount(() => {
    const onhash = () => {
      route = location.hash;
      scrollTo(0, 0);
    };
    const onvisible = () => document.visibilityState === 'visible' && void load();
    addEventListener('hashchange', onhash);
    document.addEventListener('visibilitychange', onvisible);
    void load();
    return () => {
      removeEventListener('hashchange', onhash);
      document.removeEventListener('visibilitychange', onvisible);
      timers.forEach(clearTimeout);
    };
  });
</script>

{#if loading}
  <p class="center" role="status">Encendiendo el radar…</p>
{:else if !session && token.get() && error}
  <div class="center"><p>{error}</p><button class="btn" onclick={enter}>Reintentar</button></div>
{:else if !session}
  <Welcome {notice} onenter={enter} />
{:else}
  <div class={['page', { detail: selected !== null }]}>
    <header class="top">
      <a href="#/" class="brand">Aether Radar{#if session.demo}<span>demo</span>{/if}</a>
      <nav>
        <button class="btn quiet" onclick={openAlerts}>Avisos{#if unread}<b class="count num">{unread}</b><span class="sr">sin leer</span>{/if}</button>
        <button class="btn quiet" onclick={() => (dialog = 'settings')}>Ajustes</button>
        <button class="btn primary" onclick={() => (dialog = 'add')}>Vigilar algo</button>
      </nav>
    </header>

    <div class="plot"><Radar products={tracked} selected={selectedId} /></div>

    <main>
      {#if error}<p class="error" role="alert">{error}</p>{/if}
      {#if selected}
        <!-- Lista de un elemento: al borrarlo, el detalle se desmonta sin leer un producto nulo. -->
        {#each [selected] as product (product.id)}
          <Detail {product} {wallets} demo={session.demo} onchange={put} onremoved={removed} />
        {/each}
      {:else}
        <h1>{headline}</h1>
        {#if walletError}
          <p class="error">{walletError}</p>
        {:else if !session.flowtConnected}
          <p class="hint">Solo miro precios. <button class="link" onclick={() => (dialog = 'settings')}>Conecta Flowt</button> para saber también si te llega el dinero.</p>
        {/if}

        {#if tracked.length === 0}
          <div class="empty">
            <p>Añade algo que quieras comprar y te avisaré cuando sea buen momento.</p>
            <button class="btn primary" onclick={() => (dialog = 'add')}>Vigilar algo</button>
          </div>
        {/if}
        <ul>
          {#each tracked as p (p.id)}
            <li>
              <a href="#/p/{p.id}" class={{ buy: p.assessment.signal === 'buy' }}>
                <span class="name">{p.name}</span>
                <span class="amount num">{p.currentPriceMinor === null ? '' : money(p.currentPriceMinor)}</span>
                <span class="reason"><b>{signalLabel[p.assessment.signal]}.</b> {p.lastError ?? p.assessment.reason}</span>
                {#if p.assessment.doubtfulDiscount}<span class="flag">Rebaja dudosa</span>{/if}
              </a>
            </li>
          {/each}
        </ul>

        {#if closed.length}
          <section>
            <h2>Cerrados</h2>
            {#if notSpent}<p class="hint">Llevas {money(notSpent)} sin gastar en cosas que al final no querías.</p>{/if}
            <ul>
              {#each closed as p (p.id)}
                <li>
                  <a href="#/p/{p.id}" class="closed">
                    <span class="name">{p.name}</span>
                    <span class="amount num">{p.boughtPriceMinor !== null ? money(p.boughtPriceMinor) : p.currentPriceMinor !== null ? money(p.currentPriceMinor) : ''}</span>
                    <span class="reason">{p.status === 'bought' ? 'Comprado' : 'Descartado'} {ago(p.closedAt!)}</span>
                  </a>
                </li>
              {/each}
            </ul>
          </section>
        {/if}
      {/if}
    </main>
  </div>

  {#if dialog === 'add'}
    <Dialog title="Vigilar algo" onclose={() => (dialog = null)}>
      <ProductForm {wallets} demo={session.demo} onsaved={(p) => { put(p); dialog = null; location.hash = `/p/${p.id}`; }} />
    </Dialog>
  {:else if dialog === 'settings'}
    <Dialog title="Ajustes" onclose={() => (dialog = null)}>
      <Settings {session} onchange={load} onlogout={() => leave()} />
    </Dialog>
  {:else if dialog === 'alerts'}
    <Dialog title="Avisos" onclose={closeAlerts}>
      {#if alerts.length === 0}<p>Aquí te diré cuándo comprar algo.</p>{/if}
      <ul>
        {#each alerts as alert (alert.id)}
          <li class="alert"><a href="#/p/{alert.product.id}" onclick={closeAlerts}><b>{alert.product.name}</b></a><p>{alert.message}</p><p class="hint">{ago(alert.createdAt)}</p></li>
        {/each}
      </ul>
    </Dialog>
  {/if}
{/if}

<style>
  .center { min-height: 100dvh; display: grid; place-content: center; justify-items: center; gap: 14px; padding: 20px; }
  .page { max-width: 1240px; margin: auto; padding: 0 24px 56px; display: grid; grid-template-columns: minmax(0, 1.08fr) minmax(0, 1fr); column-gap: 48px; align-items: start; }
  .top { grid-column: 1 / -1; display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 16px 0 20px; }
  .brand { font-weight: 680; font-stretch: 112%; text-decoration: none; font-size: 1.08rem; white-space: nowrap; }
  .brand span { margin-left: 8px; font-weight: 500; font-stretch: 100%; color: var(--ink-2); }
  nav { display: flex; align-items: center; gap: 4px; }
  .count { background: var(--beacon-fill); color: #fff; border-radius: 99px; min-width: 20px; padding: 0 6px; font-size: 0.8rem; line-height: 20px; }
  .plot { position: sticky; top: 16px; max-height: calc(100dvh - 32px); aspect-ratio: 1; max-width: 100%; margin: 0 auto; width: 100%; }
  main { display: grid; gap: 16px; padding-top: 8px; min-width: 0; }
  main > :global(*) { min-width: 0; }
  h1 { font-size: clamp(1.7rem, 3vw, 2.3rem); }
  h2 { font-size: 1.1rem; margin-top: 20px; }
  li a { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 2px 16px; padding: 14px 0; border-top: 1px solid var(--line-2); text-decoration: none; }
  li a:hover .name { text-decoration: underline; }
  li a.buy { background: var(--beacon-wash); border: 0; border-radius: 12px; padding: 14px 16px; margin: 0 0 8px; }
  li a.buy b { color: var(--beacon); }
  .name { font-weight: 640; overflow-wrap: anywhere; }
  .amount { font-weight: 640; }
  .reason { grid-column: 1 / -1; color: var(--ink-2); font-size: 0.94rem; }
  .reason b { color: var(--ink); font-weight: 600; }
  .flag { justify-self: start; background: var(--buff); color: var(--buff-ink); border-radius: 5px; padding: 1px 8px; font-size: 0.84rem; font-weight: 600; margin-top: 4px; }
  .closed { color: var(--ink-2); }
  .empty { display: grid; gap: 14px; justify-items: start; }
  .link { background: none; border: 0; padding: 0; text-decoration: underline; color: var(--ink); font-weight: 600; }
  .alert { padding: 12px 0; border-top: 1px solid var(--line); }
  .alert a { display: inline; padding: 0; border: 0; }
  @media (max-width: 860px) {
    .page { grid-template-columns: minmax(0, 1fr); padding: 0 16px 48px; }
    .plot { position: static; max-width: 460px; }
    .detail .plot { display: none; }
    .top { padding: 10px 0; }
    nav { gap: 0; }
  }
  @media (max-width: 420px) {
    .top { flex-wrap: wrap; }
    nav { width: 100%; justify-content: space-between; }
    nav .quiet:first-child { padding-left: 0; }
  }
</style>
