<script lang="ts">
  import Pig from './Pig.svelte'
</script>

<section aria-label="Cómo funciona">
  <article>
    <svg viewBox="0 0 70 70" aria-hidden="true">
      <g transform="rotate(-8 35 35)">
        <rect x="10" y="12" width="50" height="46" rx="6" fill="var(--surface)"/>
        <path d="M11 24H59M22 7V17M47 7V17"/>
        <path d="M18 33L29 41L37 35L51 48M41 48H51V38" stroke="var(--blue)" stroke-width="4"/>
      </g>
    </svg>
    <div><h2>Sigue el precio</h2><p>Pega el enlace de la tienda o apunta tú los cambios.</p></div>
  </article>
  <article>
    <svg viewBox="0 0 70 70" aria-hidden="true">
      <path d="M4 35 31 8 55 11 58 34 31 62Z" fill="#ff9062" stroke="#171f33"/>
      <circle cx="45" cy="21" r="4" stroke="#171f33" fill="#fbf8ee"/>
      <circle cx="28" cy="37" r="17" fill="var(--surface)"/>
      <path d="M41 50 58 64" stroke-width="7"/>
      <path d="M22 44 34 30M23 32H22M34 42H33" stroke="var(--blue)" stroke-width="3.5"/>
    </svg>
    <div><h2>Comprueba la rebaja</h2><p>Compara el descuento con los precios reales de los últimos 30 días.</p></div>
  </article>
  <article>
    <div class="pig"><Pig /></div>
    <div><h2>Mira en tu hucha</h2><p>Conecta Flowt para saber si te llega sin tocar lo que has reservado.</p></div>
  </article>
</section>

<style>
  section { border-top: 1.5px solid var(--ink); display: grid; grid-template-columns: repeat(3, 1fr); gap: 4%; padding: 38px 0 50px; }
  article { display: flex; align-items: flex-start; gap: clamp(12px, 1.4vw, 23px); }
  svg, .pig { flex: none; width: clamp(54px, 5vw, 70px); margin-top: -6px; fill: none; stroke: currentColor; stroke-width: 3; stroke-linecap: round; stroke-linejoin: round; }
  h2 { font-size: clamp(1.25rem, 1.8vw, 1.55rem); }
  p { color: var(--muted); font-size: .99rem; margin-top: 8px; max-width: 35ch; }
  @media (max-width: 950px) {
    article { flex-direction: column; }
  }
  @media (max-width: 700px) {
    section { grid-template-columns: 1fr; gap: 30px; padding-block: 34px; }
    article { flex-direction: row; gap: 18px; }
    p { margin-top: 4px; max-width: none; }
  }
</style>
