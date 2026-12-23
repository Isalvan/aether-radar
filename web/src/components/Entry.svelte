<script lang="ts">
  import ArrowRight from '@lucide/svelte/icons/arrow-right'
  import KeyRound from '@lucide/svelte/icons/key-round'
  import { googleUrl } from '../lib/aether.ts'
  import type { Config } from '../lib/types.ts'
  import Dialog from './Dialog.svelte'
  import Brand from './Brand.svelte'
  import Lookout from './Lookout.svelte'
  import ThemeToggle from './ThemeToggle.svelte'
  import Steps from './Steps.svelte'

  let { config, enter, demo, google, pending, error, clearError }: {
    config: Config
    enter: (credentials: { email: string, password: string } | { token: string }) => Promise<void>
    demo: () => void
    google: () => void
    pending: boolean
    error: string
    clearError: () => void
  } = $props()
  let open = $state(false)
  let email = $state('')
  let password = $state('')
  let token = $state('')
  let issue = $state('')
  let own = $derived(config.authMode === 'token')

  async function submit(event: SubmitEvent) {
    event.preventDefault()
    if (pending) return
    issue = own ? (token.trim() ? '' : 'Escribe tu token personal.') : (email.trim() && password ? '' : 'Escribe tu correo y tu contraseña.')
    if (!issue) await enter(own ? { token: token.trim() } : { email: email.trim(), password })
  }

  function toggle() {
    open = !open
    token = password = issue = ''
    clearError()
  }
</script>

<div class="wrap entry">
  <header>
    <Brand />
    <div class="tools"><ThemeToggle /><button class="button" disabled={pending} onclick={toggle}><KeyRound />{own ? 'Entrar con token' : 'Entrar'}</button></div>
  </header>
  <main>
    <section class="cover">
      <div class="copy">
        <h1>¿Lo compro<br/><em>o <span>espero<svg viewBox="0 0 290 24" preserveAspectRatio="none" aria-hidden="true">
          <path d="M2 19Q112-8 281 6Q297 10 281 13Q144 7 11 24Q0 24 2 19Z" fill="var(--orange)"/>
        </svg></span>?</em></h1>
        <p>Apunta lo que quieres. Aether Radar te avisa cuando el precio es bueno y tienes suficiente en tu hucha de Flowt.</p>
        <div class="demo">
          <button class="button primary" disabled={pending} onclick={demo}>
            Probar la demo <ArrowRight />
          </button>
          <small>Sin registro · Datos ficticios · Todo en tu navegador</small>
        </div>
        {#if error && !open}<div class="error" role="alert">{error}</div>{/if}
      </div>
      <div class="art"><Lookout /></div>
    </section>
    <Steps />
  </main>
</div>

{#if open}
  <Dialog title={own ? 'Entrar con token' : 'Entrar'} close={toggle} busy={pending}>
    {#if !own}
      <a class="button google" href={googleUrl(config)} onclick={google}>
        <svg width="20" height="20" viewBox="0 0 20 20" fill="none" stroke-width="3.6" aria-hidden="true">
          <path d="M3 6a8 8 0 0 1 12.6-1.6" stroke="#dc4135" />
          <path d="M3.3 14.4A8 8 0 0 1 3.2 5.8" stroke="#fabc05" />
          <path d="M15.5 15.8A8 8 0 0 1 3 14" stroke="#32a853" />
          <path d="M10 10h8q0 3.7-2.8 6" stroke="#4285f4" />
        </svg>
        Entrar con Google
      </a>
      <p class="or">o con tu correo</p>
    {/if}
    <form onsubmit={submit} novalidate>
      {#if own}
        <label>Token personal
          <input type="password" autocomplete="current-password" bind:value={token} disabled={pending} />
        </label>
        <p class="hint">El token se guarda en este navegador hasta que cierres sesión.</p>
      {:else}
        <label>Correo de Aether
          <input type="email" autocomplete="username" bind:value={email} disabled={pending} />
        </label>
        <label>Contraseña
          <input type="password" autocomplete="current-password" bind:value={password} disabled={pending} />
        </label>
      {/if}
      {#if issue || error}<p class="error" role="alert">{issue || error}</p>{/if}
      <button class="button primary" disabled={pending}>{pending ? 'Entrando…' : 'Entrar'} <ArrowRight /></button>
    </form>
  </Dialog>
{/if}

<style>
  .google { width: 100%; justify-content: center; margin-top: 6px; }
  .or { text-align: center; color: var(--muted); font-size: .94rem; margin-block: 16px 4px; }
  .tools { display: flex; align-items: center; gap: 6px; }
  header { display: flex; justify-content: space-between; align-items: center; gap: 12px; min-height: clamp(84px, 8vw, 104px); }
  header button { font-size: .97rem; }
  .cover {
    display: grid;
    grid-template-columns: 51% 49%;
    align-items: center;
    padding-block: clamp(32px, 5.2vh, 76px) clamp(48px, 7.6vh, 100px);
    min-height: min(68svh, 770px);
  }
  h1 { font-size: clamp(3rem, 7.9vw, 6.35rem); line-height: 1.04; font-weight: 760; }
  em { font-size: 1.12em; font-weight: 560; }
  h1 span { position: relative; }
  h1 svg { position: absolute; width: 100%; height: .19em; bottom: -.01em; left: .04em; transform: rotate(-1.5deg); z-index: -1; }
  .copy > p { font-size: clamp(1.14rem, 1.62vw, 1.38rem); line-height: 1.46; max-width: min(39ch, 94%); margin-top: clamp(30px, 3.2vw, 46px); }
  .demo { margin-top: clamp(24px, 2.7vw, 38px); display: inline-flex; flex-direction: column; align-items: center; gap: 12px; }
  .demo button { font-size: 1.17rem; padding: 1em 1.65em; gap: 1.2em; }
  small { font-size: .9rem; color: var(--muted); }
  .copy .error { margin-top: 16px; }
  .art { transform: rotate(-2deg); }
  @media (max-width: 760px) {
    .entry { max-width: 540px; }
    .cover { display: flex; flex-direction: column; gap: 20px; padding-block: 25px 32px; text-align: center; }
    h1 { font-size: clamp(3rem, 15.4vw, 5.75rem); }
    .copy > p { max-width: 37ch; margin-inline: auto; font-size: 1.075rem; }
    .demo { gap: 9px; }
    .demo button { min-width: 225px; font-size: 1.08rem; padding-block: .9em; }
    .art { width: min(85%, 330px); }
    header button { font-size: .9rem; padding: 8px 13px; }
    header { min-height: 74px; }
  }
  @media (max-width: 410px) {
    header { gap: 6px; }
    header button :global(svg) { display: none; }
    header button { padding-inline: 9px; font-size: .85rem; }
  }
</style>
