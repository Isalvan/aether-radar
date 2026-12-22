<script module lang="ts">
  export type Pose = 'look' | 'wait' | 'broke' | 'learn' | 'sold' | 'rest'
</script>

<script lang="ts">
  let { peek = false, pose = 'look' }: { peek?: boolean; pose?: Pose } = $props()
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
      <g class={{ shine: pose === 'look' }} fill={paper} stroke="none">
        <path d="M-38-11Q-29-37-4-38Q4-37 1-28Q-18-22-23-8Q-29 1-36-3Q-40-5-38-11Z"/>
        <circle cx="13" cy="-29" r="5.5"/>
      </g>
      <path d="M-1 39Q27 40 38 11Q39 34-1 39" stroke="#6186ff" stroke-width="3"/>
      <path d="M-58-11Q-56-34-33-49" stroke={paper} stroke-width="2.5"/>
    </g>
    <g id={uid + 'eye'}>
      <ellipse rx="23" ry="31" fill={paper}/>
      <g transform={pose === 'sold' ? 'translate(0 1)' : 'translate(-8 7)'} stroke="none">
        <ellipse rx="12" ry="19" fill={ink}/>
        <circle cx="-3" cy="-7" r="4.5" fill={paper}/>
      </g>
    </g>
    <g id={uid + 'palm'} fill={paper}>
      <path d="M-27-23Q-42-19-33-4Q-4 14 27-4Q35-14 23-22Z"/>
      <path d="M-25-10C-27-33-58-34-72-67C-79-85-62-94-51-77C-60-97-41-105-30-86C-31-101-14-101-7-84Q4-63 19-59C13-92 43-95 43-75Q43-36 21-14Q1-3-25-10Z"/>
      <path d="M-51-77Q-42-60-30-56M-30-86Q-24-69-12-64M19-59Q-3-63-7-43" stroke-width="3.5"/>
    </g>
    <g id={uid + 'grip'} fill={paper}>
      <path d="M-27 4C-56 7-35 42-6 46Q15 48 9 30Z"/>
      <path d="M-31 13C-42-10-25-37 5-38C28-40 33-20 15-14C36-16 39 5 21 9C36 17 24 37 2 36Q-24 34-31 13Z"/>
      <path d="M15-14Q4-14-7-8M21 9Q9 6-2 12" stroke-width="3.5"/>
    </g>
    <g id={uid + 'fold'} fill={paper}>
      <rect x="-3" y="-18" width="59" height="25" rx="12"/>
      <path d="M8-11Q-2-29 0-62V-108C0-130 21-129 23-111L24-103C36-115 47-105 45-85L43-66C61-72 64-50 47-25L39-12Q22-6 8-11Z"/>
      <path d="M24-103V-65M43-66Q34-62 30-45" stroke-width="3.5"/>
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

  {#snippet tag()}
    <path d="M329 102C307 63 361 16 418 15C474 14 457 54 406 47C361 42 333 1 294 24C271 39 307 78 327 94"
      stroke="currentColor" stroke-width="6"/>
    <!-- Cara y canto de cartulina -->
    <path fill={ink} d="M204 150 318 68Q339 52 359 70L460 160Q474 173 469 200L431 381Q427 403 400 399L183 360Q162 356 165 335Z"/>
    <path fill={orange} d="M197 143 312 60Q332 46 350 62L451 152Q466 166 460 194L421 372Q417 394 393 390L178 351Q156 346 161 323Z"/>
    <path fill={'url(#' + uid + 'dots)'} stroke="none" opacity=".58" d="M181 230 291 155 450 227 419 362 316 283 259 314 169 298Z"/>
    <path d="M299 86 319 71Q332 62 343 73L367 94M174 313Q166 337 188 340L207 344" stroke="#ffc496" stroke-width="4"/>
    <circle cx="329" cy="100" r="16" fill={paper}/>
    <circle cx="329" cy="100" r="7" fill={ink} stroke="none"/>
    <path d="M331 99Q349 87 364 62" stroke={ink} stroke-width="6"/>
    {#if pose === 'look'}
      <path d="M201 294Q222 341 270 320Q224 356 201 294Z" fill={ink}/>
      <path d="M193 300 208 290M265 313 273 325" stroke-width="4"/>
    {:else}
      <g transform={pose === 'wait' ? 'translate(284 175) rotate(9)' : 'translate(316 191) rotate(9)'}>
        {#if pose === 'rest'}
          <path d="M-65 0Q-44 24-23 0M23 0Q44 24 65 0" stroke-width="8"/>
        {:else}
          <use href={'#' + uid + 'eye'} x="-44"/>
          <use href={'#' + uid + 'eye'} x="44"/>
        {/if}
        {#if pose === 'wait'}
          <path d="M-39 42Q-14 64 12 43Q-11 73-39 42Z" fill={ink}/>
        {:else if pose === 'broke'}
          <path d="M-64-39Q-44-35-31-50M29-50Q44-35 64-39" stroke-width="6"/>
          <path d="M-15 72Q7 34 47 64Q9 48-15 72Z" fill={ink}/>
        {:else if pose === 'sold'}
          <path d="M-66-36Q-47-51-26-45M27-52Q46-39 65-42M-25 62Q-4 52 24 57" stroke-width="7"/>
        {:else if pose === 'learn'}
          <path d="M-62-44-33-38M26-38 55-46M-28 59Q-11 66 8 52" stroke-width="6"/>
        {:else}
          <path d="M-33 48Q-3 79 32 48Q-1 91-33 48Z" fill={ink}/>
        {/if}
      </g>
    {/if}
    <g transform="translate(335 336) rotate(10)" stroke-linecap="butt">
      <path d="M0 0V30M9 0V30M23 0V30M34 0V30M51 0V30M59 0V30" stroke-width="3"/>
      <path d="M16 0V30M42 0V30M68 0V30" stroke-width="6"/>
    </g>
  {/snippet}

  {#snippet binoculars()}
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
  {/snippet}

  {#if pose === 'look'}
    <path d="M199 270Q69 340 78 224" stroke-width="24"/>
    <g fill={paper}>
      <path d="M65 241Q42 219 67 183Q79 169 99 177L121 200L93 248Z"/>
      <path d="M66 227Q44 227 52 241Q64 259 94 259Q105 256 99 245Z"/>
      <path d="M69 181Q91 168 115 189M60 199Q75 185 104 202" stroke-width="3"/>
    </g>
    {@render tag()}
    <!-- Brazo adelantado -->
    <path d="M436 292C528 366 518 257 446 226" stroke-width="26"/>
    <path d="M468 231Q490 244 497 270" stroke={paper} stroke-width="3"/>
    {@render binoculars()}
  {:else if pose === 'wait'}
    <path d="M194 280Q154 351 132 301L98 140" stroke-width="24"/>
    {@render tag()}
    <path d="M438 258C528 278 507 359 420 300" stroke-width="26"/>
    <path d="M466 271Q491 284 490 304" stroke={paper} stroke-width="3"/>
    <g transform="translate(125 183) rotate(-8) scale(.63)" stroke-width="8">
      {@render binoculars()}
    </g>
    <g transform="translate(117 227) rotate(-12)">
      <g fill={paper}>
        <rect x="-32" y="-99" width="64" height="23" rx="11"/>
        <path d="M-27-91C-48-102-59-136-44-147Q-40-166-20-161Q-5-178 12-161C34-171 52-140 43-122Q44-99 22-91Q5-83-27-91Z"/>
        <path d="M-20-161-22-139M12-161 11-140" stroke-width="3.5"/>
        <path d="M-42-112C-52-147-23-144 2-133C17-126 11-110-4-111L-17-114"/>
      </g>
      <rect x="-22" y="-78" width="44" height="157" rx="7" fill={blue}/>
      <rect x="57" y="-11" width="18" height="22" rx="5" fill={orange}/>
      <circle cy="4" r="63" fill={ink}/>
      <circle r="63" fill={blue}/>
      <circle r="52" fill={paper}/>
      <path d="M0-42V-36M42 0H36M0 42V36M-42 0H-36"/>
      <path d="M-18-19 0 0 29-19" stroke-width="9"/>
      <circle r="7" fill={orange} stroke-width="4"/>
    </g>
  {:else if pose === 'broke'}
    <path d="M183 275Q75 358 48 275" stroke-width="24"/>
    {@render tag()}
    <path d="M437 281C549 359 331 350 250 258" stroke-width="26"/>
    <path d="M465 307Q475 327 429 328" stroke={paper} stroke-width="3"/>
    <g transform="translate(139 242) rotate(-8)">
      <path d="M-89-39Q-90-58-73-62L55-112Q74-120 75-103L80 50H-89Z" fill={blue}/>
      <path d="M-81-36Q-82-48-68-53L65-102 75 54H-81Z" fill={ink}/>
      <path d="M-69-41-30-56M17-74 45-85" stroke="#95b5ff" stroke-width="4"/>
      <path d="M-6-40-10-52" stroke={paper} stroke-width="6"/>
      <path d="M69-107 39-55 86-25Z" fill={paper}/>
      <path d="M-89-39Q-88-28-72-28H80Q94-28 94-13V67Q94 84 78 84H-66Q-89 84-89 62Z" fill={blue}/>
      <path d="M-62-15H76M76 71H-62" stroke="#95b5ff" stroke-width="4" stroke-dasharray="9 10"/>
      <path d="M96 4H29C-3 4-3 50 29 50H96Z" fill={orange}/>
      <circle cx="30" cy="27" r="10" fill={paper}/>
      <use href={'#' + uid + 'grip'} x="-83" y="12"/>
      <use href={'#' + uid + 'grip'} transform="translate(95 30) scale(-1 1)"/>
    </g>
    <path d="M111 148C103 115 174 126 163 82Q158 60 134 63" stroke="currentColor" stroke-dasharray="10 15" stroke-width="6"/>
    <g transform="translate(77 66) rotate(-31)">
      <path d="M0-12Q-3-32-14-32M0-12Q3-32 14-32" stroke="currentColor"/>
      <path d="M0-4C-47-72-68 1-32 5Q-39 32 0 16Q39 32 32 5C68 1 47-72 0-4Z" fill={paper} stroke-width="6"/>
      <ellipse rx="7" ry="17" fill={ink}/>
    </g>
  {:else if pose === 'sold'}
    <path d="M173 234C116 330 87 292 98 158" stroke-width="24"/>
    <path d="M92 181Q84 273 111 282" stroke={paper} stroke-width="3"/>
    <g transform="translate(-44 0)">
      {@render tag()}
    </g>
    <path d="M391 233C454 328 476 257 447 145" stroke-width="26"/>
    <path d="M456 169Q478 241 454 265" stroke={paper} stroke-width="3"/>
    <use href={'#' + uid + 'palm'} x="98" y="163"/>
    <use href={'#' + uid + 'palm'} transform="translate(447 150) scale(-1 1)"/>
  {:else if pose === 'learn'}
    <path d="M187 276C94 347 21 315 76 216" stroke-width="24"/>
    {@render tag()}
    <path d="M437 287C535 351 354 342 254 299" stroke-width="26"/>
    <path d="M455 307Q479 325 432 329" stroke={paper} stroke-width="3"/>
    <g transform="translate(152 232) rotate(-8)">
      <rect x="-80" y="-89" width="166" height="188" rx="14" fill={blue}/>
      <rect x="-80" y="-94" width="156" height="181" rx="12" fill={paper}/>
      <path d="M-51-105V-80M-17-105V-80M17-105V-80M51-105V-80" stroke-width="10"/>
      <path d="M-52-46H50M-52-11H50M-52 34H22" stroke={blue} stroke-width="6"/>
      <use href={'#' + uid + 'grip'} transform="translate(78 54) scale(-1 1)"/>
    </g>
    <g fill={paper}>
      <path d="M62 197Q39 202 49 220Q64 238 92 237Q107 229 94 211Z"/>
      <path d="M57 208C34 180 53 141 99 145Q111 147 119 155C132 118 159 131 150 163Q139 204 114 218Q87 230 57 208Z"/>
    </g>
    <g transform="translate(179 263) rotate(-30)">
      <rect x="-17" y="-258" width="34" height="48" rx="12" fill={orange}/>
      <path d="M-17-222H17V-42L0 0-17-42Z" fill={blue}/>
      <path d="M-7-209V-148" stroke="#95b5ff" stroke-width="4"/>
      <rect x="-19" y="-234" width="38" height="16" rx="3" fill={paper}/>
      <path d="M-17-42Q0-53 17-42L0 0Z" fill="#ffc496"/>
      <path d="M-6-15H6L0 0Z" fill={ink}/>
    </g>
    <g fill={paper}>
      <path d="M77 151C98 139 137 140 140 158Q141 171 125 172C150 168 160 193 136 196C153 209 132 228 105 221L91 216"/>
      <path d="M125 172Q107 169 94 175M136 196Q117 192 106 199" stroke-width="3.5"/>
    </g>
  {:else if pose === 'rest'}
    <path d="M200 292C109 366 21 319 104 280" stroke-width="24"/>
    <g transform="translate(6 50) rotate(-35 300 260)">
      {@render tag()}
    </g>
    <path d="M422 261C537 297 442 367 158 316" stroke-width="26"/>
    <path d="M452 276Q484 303 441 317" stroke={paper} stroke-width="3"/>
    <g transform="translate(123 301) rotate(36)">
      <use href={'#' + uid + 'fold'} transform="scale(-1 1)"/>
      <use href={'#' + uid + 'fold'}/>
    </g>
  {/if}
</svg>

<style>
  svg { display: block; width: 100%; }
  .shine { transform-origin: center; transform-box: fill-box; animation: focus-lens .46s ease-out both; }
  @keyframes focus-lens {
    0%, 45% { transform: translate(10px, 11px) scale(.8); }
    80% { transform: translate(-2px, -2px); }
  }
  @media (prefers-reduced-motion: reduce) { .shine { animation: none; } }
</style>
