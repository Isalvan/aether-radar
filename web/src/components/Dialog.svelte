<script lang="ts">
  import { onMount, type Snippet } from 'svelte'
  import { fly } from 'svelte/transition'
  import X from '@lucide/svelte/icons/x'

  import { ms } from '../lib/motion.ts'

  let { title, close, busy, children }: {
    title: string
    close: () => void
    busy: boolean
    children: Snippet
  } = $props()
  let modal: HTMLDialogElement
  const heading = $props.id()

  // Al navegar se cierra antes: esperar su salida dejaría dos pantallas a la vez.
  function leave(node: HTMLDialogElement) {
    return node.open ? fly(node, { y: 14, duration: ms(140) }) : { duration: 0 }
  }

  onMount(() => {
    const opener = document.activeElement
    modal.showModal()
    const field = modal.querySelector<HTMLInputElement>('input:not([disabled])')
    if (field && window.matchMedia('(pointer: fine)').matches) field.focus({ preventScroll: true })
    return () => {
      modal.close()
      // Si ya ha salido de la página, el navegador no devuelve el foco.
      if (document.activeElement === document.body && opener instanceof HTMLElement) opener.focus({ preventScroll: true })
    }
  })
</script>

<dialog bind:this={modal} aria-labelledby={heading} out:leave|global oncancel={(event) => {
  event.preventDefault()
  if (!busy) close()
}}>
  <header>
    <h2 id={heading}>{title}</h2>
    <button aria-label="Cerrar" onclick={close} disabled={busy}><X /></button>
  </header>
  {@render children()}
</dialog>

<style>
  dialog {
    width: min(500px, 100% - 24px);
    border: 1px solid var(--ink);
    box-shadow: 0 7px 0 var(--ink);
    padding: clamp(20px, 5vw, 34px);
    max-width: none;
    max-height: calc(100dvh - 40px);
    border-radius: 18px;
    background: var(--paper);
    color: var(--ink);
    overscroll-behavior: contain;
  }
  dialog[open] { animation: enter .2s ease-out; }
  dialog::backdrop { background: rgb(8 14 35 / .59); transition: opacity .14s; }
  dialog[open]::backdrop { animation: dim .2s ease-out; }
  /* Svelte marca como inerte lo que está saliendo. */
  :global(dialog[inert])::backdrop { opacity: 0; }
  header { display: flex; align-items: start; gap: 12px; justify-content: space-between; margin-bottom: 22px; }
  h2 { font-size: clamp(1.7rem, 4vw, 2.15rem); }
  button { flex: 0 0 44px; margin: -5px -9px 0 0; border-radius: 50%; display: grid; place-items: center; }
  button:hover { background: var(--tint); }
  @keyframes enter { from { opacity: 0; transform: translateY(10px); } }
  @keyframes dim { from { opacity: 0; } }
  @media (max-width: 540px) {
    dialog { margin: auto auto 0; width: 100%; padding-bottom: max(24px, env(safe-area-inset-bottom)); border: 0; border-radius: 20px 20px 0 0; }
    dialog :global(form .actions .button) { flex: 1; }
    dialog :global(form .actions .link) { padding-inline: 14px; }
    dialog[open] { animation: sheet .26s cubic-bezier(.2, .8, .3, 1); }
    @keyframes sheet { from { transform: translateY(60%); opacity: 0; } }
  }
</style>
