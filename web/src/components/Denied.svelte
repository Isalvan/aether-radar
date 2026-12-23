<script lang="ts">
  import ArrowUpRight from '@lucide/svelte/icons/arrow-up-right'
  import { message } from '../lib/api.ts'
  import type { Config } from '../lib/types.ts'
  import Brand from './Brand.svelte'

  let { config, logout }: { config: Config, logout: () => Promise<void> } = $props()
  let pending = $state(false)
  let error = $state('')

  async function leave() {
    pending = true
    error = ''
    try { await logout() } catch (e) { error = message(e) }
    finally { pending = false }
  }
</script>

<main class="wrap empty">
  <Brand />
  <h1>Radar no está en tu cuenta</h1>
  <p role="alert">Tu cuenta de Aether no tiene acceso a Radar. Si ya lo usabas, lo que guardaste sigue ahí por si vuelves.</p>
  <a class="button primary" href={config.aetherHubUrl}>Abrir el Hub <ArrowUpRight /></a>
  {#if error}<p class="error" role="alert">{error}</p>{/if}
  <button class="link" disabled={pending} onclick={leave}>Entrar con otra cuenta</button>
</main>
