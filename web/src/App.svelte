<script lang="ts">
  import { onMount, tick } from 'svelte'
  import { aetherLogin, aetherLogout, googleError, recall, remember } from './lib/aether.ts'
  import { api, ApiError, message, offline } from './lib/api.ts'
  import { demo, demoOpen, forgetDemo } from './lib/demo.ts'
  import { startErrors } from './lib/errors.ts'
  import { closed } from './lib/products.ts'
  import { morph } from './lib/motion.ts'
  import { detailLink, route, sharedLink } from './lib/routes.ts'
  import { Radar } from './lib/radar.svelte.ts'
  import Denied from './components/Denied.svelte'
  import Entry from './components/Entry.svelte'
  import Header from './components/Header.svelte'
  import Products from './components/Products.svelte'
  import ProductForm from './components/ProductForm.svelte'
  import Detail from './components/Detail.svelte'
  import Alerts from './components/Alerts.svelte'
  import Settings from './components/Settings.svelte'
  import Skeleton from './components/Skeleton.svelte'
  import Toast from './components/Toast.svelte'
  import type { Config, Product } from './lib/types.ts'

  const storageKey = 'aether-radar.token'
  let config = $state.raw<Config | null>(null)
  let radar = $state<Radar | null>(null)
  let denied = $state(false)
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
  let storageError = $state(false)
  let main = $state<HTMLElement>()
  const titles = { radar: 'Mi radar', cerrados: 'Cerrados', avisos: 'Avisos', ajustes: 'Ajustes' }

  function leave() {
    radar?.destroy()
    radar = null
    denied = false
    adding = false
    restoring = false
    window.scrollTo(0, 0)
  }

  // La pantalla se queda en la dirección: al volver a entrar se sigue en ella.
  function rejected(status: 401 | 403) {
    leave()
    if (status === 403) denied = true
    else {
      forgetToken()
      entryError = 'La sesión ha caducado. Vuelve a entrar.'
    }
  }

  async function logout() {
    if (radar?.me.demo) forgetDemo()
    else if (config?.authMode === 'aether') await aetherLogout(config)
    else forgetToken()
    leave()
    entryError = ''
    history.replaceState(null, '', location.pathname + location.search)
    current = route('')
    if (!config) await start()
  }

  function savedToken() {
    if (config?.authMode !== 'token') return ''
    try { return localStorage.getItem(storageKey) ?? '' } catch { return '' }
  }

  function forgetToken() {
    try { localStorage.removeItem(storageKey) } catch { storageError = true }
  }

  function show(opened: Radar) {
    closeDialogs()
    radar = opened
    denied = false
    restoring = false
    entryError = ''
    opened.refresh()
    if (shared) adding = true
    void tick().then(() => main?.focus())
  }

  async function openDemo() {
    const client = demo()
    show(new Radar(await client.me(), () => client))
  }

  async function openAccount(token: string) {
    const session = await api(token).me()
    const opened = new Radar(session, signal => api(token, signal, rejected), config!.authMode === 'token')
    opened.idealo = !!config!.idealo
    show(opened)
  }

  // Sin sesión se enseña la portada; si falla otra cosa, se puede reintentar.
  async function start() {
    if (pending) return
    if (demoOpen()) {
      void openDemo()
      // Para poder salir de la demo a la portada; si falla, se vuelve a pedir al salir.
      config = await api().config().catch(() => null)
      return
    }
    restoring = true
    pending = true
    const googleIssue = entryError
    try {
      if (!config) {
        config = await api().config()
        startErrors(config.sentryDsn, config.release)
      }
      const token = savedToken()
      if (config.authMode === 'aether' || token) await openAccount(token)
      else restoring = false
    } catch (error) {
      if (error instanceof ApiError && error.status === 401) {
        forgetToken()
        restoring = false
        entryError = googleIssue
      } else if (error instanceof ApiError && error.status === 403) {
        denied = true
        restoring = false
      } else entryError = message(error)
    } finally { pending = false }
  }

  async function enter(credentials: { email: string, password: string } | { token: string }) {
    if (pending) return
    entryError = ''
    pending = true
    try {
      if ('token' in credentials) {
        const { token } = credentials
        if (!/^[\x21-\x7e]+$/.test(token)) throw new Error('Revisa el token personal. No puede contener espacios.')
        await openAccount(token)
        try { localStorage.setItem(storageKey, token) } catch { storageError = true }
      } else {
        await aetherLogin(config!, credentials.email, credentials.password)
        await openAccount('')
      }
    } catch (error) {
      if (error instanceof ApiError && error.status === 403) denied = true
      else entryError = message(error)
    } finally { pending = false }
  }

  // Quien recupera el acceso en el Hub sigue donde estaba, sin tener que recargar.
  async function recheck() {
    if (!denied || pending) return
    pending = true
    try { await openAccount(savedToken()) } catch (error) {
      if (error instanceof ApiError && error.status === 401) rejected(401)
    } finally { pending = false }
  }

  function retry() {
    if (radar) radar.refresh()
    else if (restoring) void start()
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
    entryError = googleError(location.search)
    const pendingEntry = recall()
    if (pendingEntry) {
      shared ||= pendingEntry.shared
      if (!location.hash && pendingEntry.hash) current = route(pendingEntry.hash)
    }
    if (location.search || pendingEntry) history.replaceState(null, '', location.pathname + (location.hash || pendingEntry?.hash || ''))
    void start()
    let hiddenAt = 0
    function resume() {
      if (document.visibilityState !== 'visible') {
        hiddenAt ||= Date.now()
        return
      }
      if (denied) void recheck()
      if (radar && online) {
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
<svelte:window onhashchange={() => navigate()} onpopstate={() => recheck()} onoffline={() => online = false} ononline={() => { online = true; retry() }} />

{#if !online}<p class="notice banner" role="status">{offline}</p>{/if}
{#if restoring}
  <main class="wrap empty">
    {#if entryError && !pending}
      <p role="alert">{entryError}</p>
      <button class="button primary" onclick={retry}>Reintentar</button>
    {:else}
      <p role="status">Abriendo tu radar…</p>
    {/if}
  </main>
{:else if denied && config}
  <Denied {config} {logout} />
{:else if !radar && config}
  <Entry {config} {enter} demo={openDemo} google={() => remember(location.hash, shared)} {pending} error={entryError} clearError={() => entryError = ''} />
{:else if radar}
  <Header section={page} unread={radar.unread} demo={!!radar.me.demo} add={() => adding = true} />
  <main class="wrap page" tabindex="-1" bind:this={main}>
    {#if storageError}<p class="notice" role="alert">Este navegador no permite guardar el token. La sesión se perderá al recargar.</p>{/if}
    <!-- Si ha caído todo, basta con un aviso. -->
    {#if radar.walletError && current.page !== 'ajustes' && !radar.listError && !radar.alertError}
      <div class="notice row" role="status">{radar.walletError} <button class="link" onclick={() => radar?.loadWallets()}>Reintentar</button></div>
    {/if}
    {#if current.page === 'ajustes'}
      <Settings {radar} {logout} />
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
