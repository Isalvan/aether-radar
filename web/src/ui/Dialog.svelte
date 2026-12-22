<script lang="ts">
  import type { Snippet } from 'svelte';

  let { title, onclose, children }: { title: string; onclose: () => void; children: Snippet } = $props();
  let element: HTMLDialogElement;

  $effect(() => element.showModal());
</script>

<dialog bind:this={element} {onclose} aria-label={title} onclick={(e) => e.target === element && element.close()}>
  <div class="body">
    <header>
      <h2>{title}</h2>
      <button class="btn quiet" type="button" onclick={() => element.close()}>Cerrar</button>
    </header>
    {@render children()}
  </div>
</dialog>

<style>
  dialog { width: min(480px, calc(100vw - 24px)); max-height: calc(100dvh - 24px); padding: 0; border: 1px solid var(--line-2); border-radius: 14px; background: var(--sheet); color: var(--ink); }
  dialog::backdrop { background: rgb(8 22 30 / 0.5); }
  .body { display: grid; gap: 18px; padding: 20px; }
  header { display: flex; align-items: center; justify-content: space-between; gap: 12px; }
  h2 { font-size: 1.3rem; }
</style>
