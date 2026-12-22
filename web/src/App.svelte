<script lang="ts">
  import { onMount, tick } from 'svelte'
  import { api, ApiError, message, offline } from './lib/api.ts'
  import { closed } from './lib/products.ts'
  import { morph } from './lib/motion.ts'
  import { detailLink, route, sharedLink } from './lib/routes.ts'
  import { Radar } from './lib/radar.svelte.ts'
  import Entry from './components/Entry.svelte'
  import Header from './components/Header.svelte'
  import Products from './components/Products.svelte'
  import ProductForm from './components/ProductForm.svelte'
  import Detail from './components/Detail.svelte'
  import Alerts from './components/Alerts.svelte'
  import Settings from './components/Settings.svelte'
  import Skeleton from './components/Skeleton.svelte'
  import Toast from './components/Toast.svelte'
  import type { Product } from './lib/types.ts'

  const storageKey = 'aether-radar.token'
  let radar = $state<Radar | null>(null)
  let current = $state(route(location.hash))
  let product = $derived(radar?.products.find(item => item.id === current.id))
  let page = $derived(product && closed(product) ? 'cerrados' : current.page)
  let adding = $state(false)
  let shared = $state(sharedLink(location.search))
  // Producto que se abre o se cierra: su vale une la lista con la ficha.
  let opened = $state('')
  let online = $state(navigator.onLine)
  let pending = $state(false)
  let restoring = $state(true)
  let entryError = $state('')
  let savedKey = $state('')
  let storageError = $state(false)
  let main = $state<HTMLElement>()
  const titles = { radar: 'Mi radar', cerrados: 'Cerrados', avisos: 'Avisos', ajustes: 'Ajustes' }

  function logout(expired = false) {
    radar?.destroy()
    radar = null
    savedKey = ''
    adding = false
    restoring = false
    try { localStorage.removeItem(storageKey) } catch { storageError = true }
    entryError = expired ? 'La sesión ha caducado. Vuelve a entrar o prueba otra demo.' : ''
    history.replaceState(null, '', location.pathname + location.search)
    current = route('')
    window.scrollTo(0, 0)
  }

  async function login(key?: string) {
    if (pending) return
    entryError = ''
    pending = true
    try {
      if (key !== undefined && (!key || !/^[\x21-\x7e]+$/.test(key))) {
        throw new Error('Revisa el token personal. No puede contener espacios.')
      }
      const session = key ? await api(key).me() : await api().demo()
      const token = key || session.token
      if (!token) throw new Error('No se ha podido abrir la sesión.')
      try {
        localStorage.setItem(storageKey, token)
        storageError = false
      } catch { storageError = true }
      closeDialogs()
      radar = new Radar({ ...session, token: null }, token, () => logout(true))
      savedKey = ''
      restoring = false
      radar.refresh()
      if (shared) adding = true
      void tick().then(() => main?.focus())
    } catch (error) {
      if (restoring && error instanceof ApiError && error.status === 401) logout(true)
      else entryError = message(error)
    } finally { pending = false }
  }

  function retry() {
    if (savedKey) void login(savedKey)
    else radar?.refresh()
  }

  // Un diálogo que aún se está cerrando no dejaría mover el foco.
  function closeDialogs() {
    for (const dialog of document.querySelectorAll('dialog')) dialog.close()
  }

  async function navigate(prepare?: () => void) {
    const next = route(location.hash)
    stopAdding()
    if (next.page === 'avisos') void radar?.loadAlerts(true)
    opened = next.id || current.id || ''
    await tick()
    closeDialogs()
    await morph(async () => {
      const previous = current
      prepare?.()
      current = next
      await tick()
      place(previous)
    })
  }

  function stopAdding() {
    adding = false
    shared = ''
  }

  function place(previous: typeof current) {
    if (previous.id && !current.id) {
      const row = main?.querySelector<HTMLAnchorElement>('a[href="' + detailLink(previous.id) + '"]')
      if (row) {
        row.focus({ preventScroll: true })
        row.scrollIntoView({ block: 'nearest' })
        return
      }
    }
    window.scrollTo(0, 0)
    main?.focus({ preventScroll: true })
  }

  function created(product: Product) {
    adding = false
    location.hash = detailLink(product.id)
  }

  function removed() {
    const id = current.id!
    history.replaceState(null, '', '#' + page)
    // Se quita junto con la ficha para que no asome «Producto no encontrado».
    void navigate(() => radar?.forget(id))
  }

  onMount(() => {
    if (location.search) history.replaceState(null, '', location.pathname + location.hash)
    try { savedKey = localStorage.getItem(storageKey) || '' } catch { storageError = true }
    if (savedKey) void login(savedKey)
    else restoring = false
    let hiddenAt = 0
    function resume() {
      if (document.visibilityState !== 'visible') {
        hiddenAt ||= Date.now()
        return
      }
      if (radar?.me.expiresAt && Date.parse(radar.me.expiresAt) <= Date.now()) logout(true)
      else if (radar && online) {
        if (hiddenAt && Date.now() - hiddenAt >= 60000) radar.refresh()
        else if (!radar.alertLoading) void radar.loadAlerts(true)
      }
      hiddenAt = 0
    }
    const timer = window.setInterval(resume, 60000)
    document.addEventListener('visibilitychange', resume)
    return () => {
      clearInterval(timer)
      document.removeEventListener('visibilitychange', resume)
      radar?.destroy()
    }
  })
</script>

<svelte:head>
  <title>{radar ? (product?.name || titles[page]) + ' · Aether Radar' : 'Aether Radar · ¿Lo compro o espero?'}</title>
</svelte:head>
<svelte:window onhashchange={() => navigate()} onoffline={() => online = false} ononline={() => { online = true; retry() }} />

{#if !online}<p class="notice banner" role="status">{offline}</p>{/if}
{#if restoring}
  <main class="wrap empty">
    {#if entryError && !pending}
      <p role="alert">{entryError}</p>
      <button class="button primary" onclick={retry}>Reintentar</button>
      <button class="link" onclick={() => logout()}>Cerrar sesión</button>
    {:else}
      <p role="status">Abriendo tu radar…</p>
    {/if}
  </main>
{:else if !radar}
  <Entry {login} {pending} error={entryError} clearError={() => entryError = ''} />
{:else}
  <Header section={page} unread={radar.unread} demo={radar.me.demo} add={() => adding = true} />
  <main class="wrap page" tabindex="-1" bind:this={main}>
    {#if storageError}<p class="notice" role="alert">Este navegador no permite guardar el token. La sesión se perderá al recargar.</p>{/if}
    <!-- Si ha caído todo, basta con un aviso. -->
    {#if radar.walletError && current.page !== 'ajustes' && !radar.listError && !radar.alertError}
      <div class="notice row" role="status">{radar.walletError} <button class="link" onclick={() => radar?.loadWallets()}>Reintentar</button></div>
    {/if}
    {#if current.page === 'ajustes'}
      <Settings {radar} logout={() => logout()} />
    {:else if current.page === 'avisos'}
      <Alerts {radar} />
    {:else}
      {#if radar.listError}
        <div class="notice row" role="alert">{radar.listError}<button class="link" disabled={radar.loading} onclick={() => radar?.loadProducts()}>Reintentar</button></div>
      {/if}
      {#if radar.loading && !radar.products.length}
        <Skeleton />
      {:else if current.id}
        {#if product}
          {#key current.id}<Detail {radar} {product} {removed} />{/key}
        {:else if !radar.listError}
          <div class="empty"><h1>Producto no encontrado</h1><a class="link" href="#radar">Volver a mi radar</a></div>
        {/if}
      {:else if radar.products.length || !radar.listError}
        {#key page}<Products {radar} {opened} archive={page === 'cerrados'} add={() => adding = true} />{/key}
      {/if}
    {/if}
  </main>
  <Toast {radar} />
  {#if adding}
    <ProductForm {radar} {shared} close={stopAdding} saved={created} />
  {/if}
{/if}

<style>
  .banner { border-radius: 0; text-align: center; }
  .page > .notice { margin-bottom: 27px; }
  @media (max-width: 900px) {
    :global(html) { scroll-padding-bottom: calc(82px + env(safe-area-inset-bottom)); }
    .page { padding-bottom: calc(110px + env(safe-area-inset-bottom)); }
  }
</style>
