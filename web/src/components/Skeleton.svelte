<!-- Ocupa el sitio del vale y de las filas para que nada salte al llegar los datos. -->
<div role="status">
  <span class="hidden">Consultando productos…</span>
  <div class="title"></div>
  <div class="ticket"></div>
  {#each [62, 48, 70] as width}
    <div class="line"><i style:width={width + '%'}></i><i class="price"></i></div>
  {/each}
</div>

<style>
  .title, .ticket, i { background: var(--tint); display: block; animation: breathe 1.4s ease-in-out infinite alternate; }
  .title { height: clamp(2.1rem, 5vw, 4.25rem); width: min(420px, 75%); border-radius: 10px; }
  .ticket { height: 190px; border-radius: 17px; margin-block: clamp(24px, 2.7vw, 36px) 40px; }
  .line { display: flex; justify-content: space-between; gap: 24px; border-top: 1px solid var(--line); padding-block: 30px; }
  i { height: 1.3rem; border-radius: 6px; }
  .price { width: 84px; flex: none; }
  @keyframes breathe { to { opacity: .45; } }
</style>
