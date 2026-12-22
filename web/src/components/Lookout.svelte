<script lang="ts">
  let { peek = false }: { peek?: boolean } = $props()
  const uid = $props.id()
  const ink = '#171f33'
  const blue = '#2c51df'
  const paper = '#fff9e9'
  const orange = '#ff7849'
</script>

<svg viewBox={peek ? '12 0 518 356' : '0 0 580 530'} fill="none" stroke={ink} stroke-width="5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
  <defs>
    <pattern id={uid + 'dots'} width="7" height="7" patternUnits="userSpaceOnUse" patternTransform="rotate(26)">
      <circle cx="3.5" cy="3.5" r="1.55" fill={ink} stroke="none"/>
    </pattern>
    <g id={uid + 'glass'}>
      <path d="M-50-46-10-79C36-111 109-49 87 2L57 43Z" fill={blue}/>
      <path d="M25-75Q74-65 81-18M37-69Q65-58 74-31" stroke="#95b5ff" stroke-width="3"/>
      <circle r="69" fill={blue}/>
      <circle r="56" fill={paper} stroke-width="4"/>
      <circle r="49" fill={ink} stroke="none"/>
      <g class="shine" fill={paper} stroke="none">
        <path d="M-38-11Q-29-37-4-38Q4-37 1-28Q-18-22-23-8Q-29 1-36-3Q-40-5-38-11Z"/>
        <circle cx="13" cy="-29" r="5.5"/>
      </g>
      <path d="M-1 39Q27 40 38 11Q39 34-1 39" stroke="#6186ff" stroke-width="3"/>
      <path d="M-58-11Q-56-34-33-49" stroke={paper} stroke-width="2.5"/>
    </g>
    <g id={uid + 'shoe'}>
      <path d="M-26-50H23L19-9L-26-3Z" fill={paper}/>
      <rect x="-32" y="-57" width="60" height="15" rx="7" fill={paper}/>
      <path d="M-25-33H20M-25-26H20" stroke={orange} stroke-width="4"/>
      <path d="M-27-13Q-10-3 15-15Q27-21 32-6L36 24Q35 40 22 42H-93Q-116 39-110 19Q-105-3-69-1L-43-19Q-30-24-27-13Z" fill={blue}/>
      <path d="M-110 25C-110 6-94-4-67-1Q-47 4-49 26" fill={paper}/>
      <path d="M-110 23Q-42 30 35 20Q44 32 34 41Q26 47-79 45Q-121 46-110 23Z" fill={paper}/>
      <path d="M-107 35Q-54 42 36 32" stroke-width="2.5"/>
      <path d="M-53-11-40 1M-41-17-28-5" stroke={paper} stroke-width="6"/>
      <circle cx="7" cy="4" r="9" stroke-width="3" fill={paper}/>
      <path d="M-79 5Q-94 8-97 17" stroke-width="2.5"/>
    </g>
    <path id={uid + 'spark'} d="M0-29Q3-4 23 0Q3 3 0 29Q-4 3-23 0Q-3-4 0-29Z"/>
  </defs>

  {#if !peek}
    <g stroke="none" fill="var(--blue)">
      <ellipse cx="288" cy="499" rx="194" ry="12"/>
      <ellipse cx="131" cy="491" rx="67" ry="5"/>
      <ellipse cx="113" cy="511" rx="18" ry="2"/>
      <ellipse cx="479" cy="494" rx="26" ry="3"/>
      <use href={'#' + uid + 'spark'} x="150" y="65"/>
      <use href={'#' + uid + 'spark'} transform="translate(509 124) scale(.64)"/>
      <use href={'#' + uid + 'spark'} transform="translate(54 330) scale(.63)"/>
    </g>
    <g stroke="var(--blue)" stroke-width="6">
      <path d="M89 133 63 108M69 163 18 153M55 195 30 200"/>
      <path d="M467 389 505 380M460 405 519 399M481 419 499 420" stroke-width="4"/>
    </g>
    <g stroke={ink} stroke-width="29">
      <path d="M251 337Q238 411 158 411M347 349C365 393 436 348 447 410"/>
    </g>
    <use href={'#' + uid + 'shoe'} transform="translate(170 437) rotate(25)"/>
    <use href={'#' + uid + 'shoe'} transform="translate(451 440) rotate(-10)"/>
  {/if}

  <!-- Lazo de la etiqueta, brazo izquierdo y guante -->
  <path d="M329 102C307 63 361 16 418 15C474 14 457 54 406 47C361 42 333 1 294 24C271 39 307 78 327 94"
    stroke="currentColor" stroke-width="6"/>
  <path d="M199 270Q69 340 78 224" stroke-width="24"/>
  <g fill={paper}>
    <path d="M65 241Q42 219 67 183Q79 169 99 177L121 200L93 248Z"/>
    <path d="M66 227Q44 227 52 241Q64 259 94 259Q105 256 99 245Z"/>
    <path d="M69 181Q91 168 115 189M60 199Q75 185 104 202" stroke-width="3"/>
  </g>

  <!-- Cara y canto de cartulina -->
  <path fill={ink} d="M204 150 318 68Q339 52 359 70L460 160Q474 173 469 200L431 381Q427 403 400 399L183 360Q162 356 165 335Z"/>
  <path fill={orange} d="M197 143 312 60Q332 46 350 62L451 152Q466 166 460 194L421 372Q417 394 393 390L178 351Q156 346 161 323Z"/>
  <path fill={'url(#' + uid + 'dots)'} stroke="none" opacity=".58" d="M181 230 291 155 450 227 419 362 316 283 259 314 169 298Z"/>
  <path d="M299 86 319 71Q332 62 343 73L367 94M174 313Q166 337 188 340L207 344" stroke="#ffc496" stroke-width="4"/>
  <circle cx="329" cy="100" r="16" fill={paper}/>
  <circle cx="329" cy="100" r="7" fill={ink} stroke="none"/>
  <path d="M331 99Q349 87 364 62" stroke={ink} stroke-width="6"/>
  <path d="M201 294Q222 341 270 320Q224 356 201 294Z" fill={ink}/>
  <path d="M193 300 208 290M265 313 273 325" stroke-width="4"/>
  <g transform="translate(335 336) rotate(10)" stroke-linecap="butt">
    <path d="M0 0V30M9 0V30M23 0V30M34 0V30M51 0V30M59 0V30" stroke-width="3"/>
    <path d="M16 0V30M42 0V30M68 0V30" stroke-width="6"/>
  </g>

  <!-- Brazo adelantado -->
  <path d="M436 292C528 366 518 257 446 226" stroke-width="26"/>
  <path d="M468 231Q490 244 497 270" stroke={paper} stroke-width="3"/>
  <g fill={paper}>
    <path d="M437 210Q456 196 463 215Q463 249 436 261Q416 268 416 249Z"/>
    <path d="M364 205C353 193 348 173 358 164C370 152 382 161 387 168Q407 146 426 174Q453 181 448 210Q445 238 416 248Q389 261 358 239Z"/>
    <path d="M386 167Q397 177 398 194M425 174Q433 188 424 202M362 164Q375 165 380 178" stroke-width="3.5"/>
  </g>

  <!-- Prismáticos -->
  <path d="M177 153Q215 111 269 149L336 186L312 235L164 214Z" fill={blue}/>
  <use href={'#' + uid + 'glass'} x="153" y="213"/>
  <path d="M212 190Q240 177 258 201L252 236Q234 218 218 228Z" fill={blue}/>
  <circle cx="236" cy="201" r="13" fill={ink}/>
  <circle cx="233" cy="198" r="4" fill={paper} stroke="none"/>
  <use href={'#' + uid + 'glass'} x="310" y="236"/>
  <path d="M397 192Q393 165 370 165Q355 169 365 187Q380 206 365 217Q352 229 369 241Q395 260 423 232" fill={paper}/>
  <path d="M390 218Q407 212 415 222" stroke-width="3"/>
</svg>

<style>
  svg { display: block; width: 100%; }
  .shine { transform-origin: center; transform-box: fill-box; animation: focus-lens 1.15s ease-out both; }
  @keyframes focus-lens {
    0%, 45% { transform: translate(10px, 11px) scale(.8); }
    80% { transform: translate(-2px, -2px); }
  }
  @media (prefers-reduced-motion: reduce) { .shine { animation: none; } }
</style>
