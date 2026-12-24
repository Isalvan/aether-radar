<script lang="ts">
  import { untrack } from 'svelte'
  import { euroText, money } from '../lib/money.ts'
  import { closed, date, priceOrigin, safeUrl } from '../lib/products.ts'
  import { fly } from 'svelte/transition'
  import { ms } from '../lib/motion.ts'
  import type { Product, Signal } from '../lib/types.ts'
  import Lookout, { type Pose } from './Lookout.svelte'

  let { product }: { product: Product } = $props()
  const verdicts: Record<Signal, [string, string, Pose]> = {
    buy: ['Compra', 'ahora', 'look'],
    wait_price: ['Aún', 'no', 'wait'],
    wait_money: ['Mejor', 'espera', 'broke'],
    wait_both: ['Mejor', 'espera', 'broke'],
    learning: ['Aún es', 'pronto', 'learn'],
    money_unknown: ['Saldo sin', 'confirmar', 'learn'],
    sold_out: ['Está', 'agotado', 'sold'],
  }
  // Borde ondulado de sello de caucho.
  const scallop = 'M' + Array.from({ length: 16 }, (_, i) => {
    const at = (turn: number, radius: number) => [60 + radius * Math.cos(turn * Math.PI / 8), 60 + radius * Math.sin(turn * Math.PI / 8)].map(n => n.toFixed(1)).join(' ')
    return (i ? '' : at(0, 49)) + 'Q' + at(i + .5, 59) + ' ' + at(i + 1, 49)
  }).join('') + 'Z'
  let signal = $derived(product.assessment.signal)
  let [start, emphasis, pose] = $derived(verdicts[signal])
  let done = $derived(closed(product))
  let paid = $derived(product.status === 'bought' ? product.boughtPriceMinor : null)
  let price = $derived(paid ?? product.currentPriceMinor)
  let origin = $derived(paid === null ? priceOrigin(product) : null)
  let amount = $derived(price === null ? 'Sin leer' : money(price))
  // El sello solo cae cuando se cierra delante de ti, no al abrir la ficha.
  const before = untrack(() => product.status)
  let failedImage = $state('')
  let image = $derived(safeUrl(product.imageUrl, true))
</script>

<section class={['ticket', { ready: !done && signal === 'buy', done }]} aria-live="polite">
  <div class="decision">
    {#if done}
      <h2>{product.status === 'bought' ? 'Comprado' : 'Descartado'}</h2>
      <p>
        {#if product.closedAt}El {date(product.closedAt)}.{/if}
        {#if paid !== null && product.currentPriceMinor !== null && paid !== product.currentPriceMinor}
          El último precio visto es {money(product.currentPriceMinor)}.
        {/if}
      </p>
    {:else}
      <h2>{start} <em>{emphasis}{#key signal}<svg viewBox="0 0 200 16" preserveAspectRatio="none" aria-hidden="true">
        <path d="M1 12Q74-5 195 4Q204 6 195 10Q112 5 5 16Q0 16 1 12Z" fill="var(--orange)"/>
      </svg>{/key}</em></h2>
      <p>{euroText(product.assessment.reason)}</p>
    {/if}
  </div>
  {#if image && failedImage !== image}
    <div class="photo">
      <img src={image} alt="" referrerpolicy="no-referrer" onerror={() => failedImage = image || ''} />
    </div>
  {:else if done}
    <svg class={['seal', { stamp: product.status !== before }]} viewBox="0 0 120 120" fill="none" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
      <path stroke-width="4" d={scallop}/>
      <circle cx="60" cy="60" r="38" stroke-width="2.5" stroke-dasharray="1 7"/>
      <path stroke-width="9" d={product.status === 'bought' ? 'M42 61 55 74 80 47' : 'M46 46 74 74M74 46 46 74'}/>
    </svg>
  {:else}
    <div class="mascot"><Lookout peek {pose} /></div>
  {/if}
  <div class="stub">
    <span>{paid !== null ? 'Pagaste' : done ? 'Último precio' : signal === 'sold_out' ? 'Último precio' : 'Precio actual'}</span>
    {#key amount}
      <strong class="display price" style:--chars={amount.length} in:fly={{ y: 16, duration: ms(260) }}>{amount}</strong>
    {/key}
    {#if origin}<small>{origin}</small>{/if}
  </div>
</section>

<style>
  .ticket {
    --seam: var(--edge);
    background: var(--tint);
    color: var(--ink);
    display: grid;
    grid-template-columns: minmax(0, 1fr) 19% 34%;
    align-items: center;
    border-radius: 18px;
    isolation: isolate;
    /* El sello cae a doble tamaño: no debe ensanchar la página. */
    overflow: clip; overflow-clip-margin: 14px;
    view-transition-name: vale;
    transition: background-color .3s, color .3s;
  }
  .ready { background: #2445ce; color: #fffaf0; --seam: #a3b6ff; }
  .done { background: var(--surface); }
  .decision { padding: clamp(24px, 3.2vw, 46px) 6px clamp(24px, 3.2vw, 46px) clamp(22px, 3vw, 40px); }
  h2 { font-size: clamp(2.1rem, 4.2vw, 3.75rem); line-height: 1.12; }
  em { position: relative; font-size: 1.05em; }
  .ready em { color: inherit; }
  em svg { position: absolute; width: 100%; height: .2em; bottom: -.035em; left: 0; z-index: -1; animation: underline .42s .2s ease-out backwards; }
  @keyframes underline { from { clip-path: inset(-50% 100% -50% 0); } to { clip-path: inset(-50% 0 -50% 0); } }
  .seal { width: min(100%, 140px); padding: 8px; justify-self: center; color: var(--rust); transform: rotate(-11deg); }
  .stamp { animation: stamp .36s .12s cubic-bezier(.3, 1.4, .5, 1) backwards; }
  @keyframes stamp { from { opacity: 0; transform: rotate(4deg) scale(2); } }
  p { margin-top: 20px; font-size: clamp(1.05rem, 1.54vw, 1.28rem); max-width: 39ch; }
  p:empty { display: none; }
  .mascot { align-self: end; margin-right: 10px; }
  .photo { padding: 18px 22px 18px 6px; justify-self: center; width: min(100%, 172px); }
  img { display: block; width: 100%; aspect-ratio: 1; background: white; object-fit: contain; border: 6px solid white; box-shadow: 1px 3px 0 #171f3338; transform: rotate(4deg); }
  .stub {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 4px;
    position: relative;
    align-self: stretch;
    border-left: 2px dashed var(--seam);
    padding: 22px clamp(16px, 2vw, 30px);
    container-type: inline-size;
  }
  .stub::before, .stub::after {
    content: ''; position: absolute; background: var(--paper); width: 26px; height: 26px;
    border-radius: 50%; left: -14px;
  }
  .stub::before { top: -13px; }
  .stub::after { bottom: -13px; }
  .stub span { font-weight: 580; }
  .price { font-size: min(5.2rem, 24cqi, calc(166cqi / var(--chars))); white-space: nowrap; }
  @media (max-width: 740px) {
    .ticket { grid-template-columns: 1fr; }
    .decision { padding: 23px 21px; }
    h2 { font-size: clamp(1.95rem, 8.6vw, 2.8rem); }
    p { margin-top: 15px; }
    .photo, .mascot, .seal { grid-area: 2 / 1; justify-self: end; z-index: 1; margin-right: 12px; }
    .mascot { width: min(31%, 145px); }
    .seal { width: 108px; }
    .photo { width: min(30%, 110px); padding: 12px 6px; }
    img { border-width: 4px; }
    .stub { grid-area: 2 / 1; padding: 17px 36% 17px 21px; align-items: start; border-left: 0; border-top: 2px dashed var(--seam); }
    .stub::before, .stub::after { top: -14px; }
    .stub::before { left: -13px; }
    .stub::after { right: -13px; left: auto; }
    .price { font-size: min(3.2rem, 25cqi, calc(166cqi / var(--chars))); }
  }
</style>
