<script lang="ts">
  import Archive from '@lucide/svelte/icons/archive'
  import Bell from '@lucide/svelte/icons/bell'
  import Plus from '@lucide/svelte/icons/plus'
  import Radar from '@lucide/svelte/icons/radar'
  import Settings2 from '@lucide/svelte/icons/settings-2'
  import type { Page } from '../lib/routes.ts'
  import Brand from './Brand.svelte'
  import ThemeToggle from './ThemeToggle.svelte'
  let { section, unread, demo, add }: {
    section: Page
    unread: number
    demo: boolean
    add: () => void
  } = $props()

  const pages = [
    { id: 'radar', label: 'Mi radar', Icon: Radar },
    { id: 'cerrados', label: 'Cerrados', Icon: Archive },
    { id: 'avisos', label: 'Avisos', Icon: Bell },
    { id: 'ajustes', label: 'Ajustes', Icon: Settings2 },
  ]
</script>

<header>
  <div class="wrap">
    <div class="logo">
      <a href="#radar" aria-label="Aether Radar, inicio"><Brand /></a>
      {#if demo}<span>Demo</span>{/if}
    </div>
    <nav aria-label="Principal" style:--at={pages.findIndex(page => page.id === section)}>
      {#each pages as { id, label, Icon }}
        <a href={'#' + id} aria-current={section === id ? 'page' : undefined}>
          <Icon /> {label}
          {#if id === 'avisos' && unread}
            {#key unread}<span class="badge" aria-label={unread + ' sin leer'}>{unread}</span>{/key}
          {/if}
        </a>
      {/each}
    </nav>
    <div class="tools"><ThemeToggle /><button class="button primary" onclick={add}><Plus />Añadir</button></div>
  </div>
</header>

<style>
  header { border-bottom: 1px solid var(--line); view-transition-name: header; position: relative; z-index: 4; }
  .wrap { display: flex; justify-content: space-between; align-items: center; gap: 12px; min-height: 88px; }
  .tools { display: flex; align-items: center; gap: 6px; flex: none; }
  .logo, .logo a { display: flex; align-items: center; gap: 12px; min-height: 44px; }
  .logo > span { border: 1px solid var(--edge); color: var(--muted); font-size: .79rem; padding: 2px 6px; border-radius: 5px; font-weight: 630; }
  nav { display: flex; align-items: stretch; gap: clamp(18px, 2.5vw, 36px); align-self: stretch; }
  nav a { display: flex; gap: 7px; align-items: center; font-weight: 620; color: var(--muted); position: relative; }
  nav a[aria-current], nav a:hover { color: var(--blue); }
  nav a[aria-current]::after { content: ''; position: absolute; inset: auto 0 -1px; height: 3px; background: currentColor; }
  .badge { display: grid; place-items: center; background: var(--orange); color: #171f33; font-size: .8rem; font-weight: 800; border-radius: 100px; min-width: 21px; padding: 0 5px; height: 21px; }
  .badge { animation: pop .32s cubic-bezier(.3, 1.6, .5, 1); }
  @keyframes pop { from { transform: scale(.4); } }
  @media (max-width: 1050px) and (min-width: 901px) { nav :global(svg), .logo > span { display: none; } }
  @media (max-width: 900px) {
    .wrap { min-height: 72px; }
    nav {
      background: var(--paper); border-top: 1px solid var(--line);
      position: fixed; bottom: 0; inset-inline: 0; z-index: 4; view-transition-name: nav;
      display: grid; grid-template-columns: repeat(4, 1fr); gap: 0;
      padding-bottom: env(safe-area-inset-bottom);
    }
    nav a { font-size: .81rem; flex-direction: column; justify-content: center; gap: 4px; padding: 9px 0; min-height: 68px; }
    nav a :global(svg) { width: 23px; height: 23px; }
    nav a[aria-current]::after { content: none; }
    /* Una sola marca que se desliza de una sección a otra. */
    nav::before {
      content: ''; position: absolute; top: -1px; left: 6%; width: 13%; height: 3px; border-radius: 0 0 3px 3px;
      background: var(--blue); transform: translateX(calc(var(--at) * 25vw)); transition: transform .28s cubic-bezier(.3, 1.2, .5, 1);
    }
    nav a:focus-visible { outline-offset: -5px; }
    .badge { position: absolute; top: 4px; left: calc(50% + 6px); }
    button { font-size: .95rem; padding: .65em .95em; }
  }
  @media (max-width: 430px) { .logo > span { display: none; } }
</style>
