# Aether Radar

Vigila precios y dice cuándo comprar. Instrucciones para cualquier agente; lo que pida Alvaro en la tarea manda.

## Lo vigente
- Repo propio con Symfony y API Platform, fuera de aether-backend. Es a propósito.
- Lee las huchas de Flowt y nunca escribe en él. No se conecta con Zenith.
- El acceso lo da la cuenta de Aether, no el radar. La conexión con Flowt tiene que ser automática. Lo que tiene que pasar está en el vault: `indice/comportamiento-comun.md` y el índice de este proyecto.
- Si el precio no está claro, no se inventa: se pide a mano. No se salta el bloqueo de las tiendas. Con `APIFY_TOKEN`, si una tienda bloquea se mira en idealo.es por Apify, solo Amazon, MediaMarkt, PcComponentes y Fnac, una vez al día (`RADAR-PRECIO-*`).
- Solo euros.
- Publicado desde el 2026-12-24 en https://radar.aetherhub.es. Se actualiza a mano, con los pasos de [INSTALAR.md](INSTALAR.md).
- Los errores se avisan a Sentry solo desde la versión publicada, sin importes, correos ni datos de salud (AETHER-ERRORES-1 y 2). En una instalación propia viene apagado.

## Cómo se programa aquí
- `api/src/Pricing` son clases puras, sin base de datos. `api/src/State` lleva los providers y processors.
- Cada cuenta ve solo lo suyo, filtrado en un único sitio (`api/src/Doctrine/OwnerExtension.php`). Lo ajeno da 404.
- El servidor visita enlaces que escribe el usuario: no aflojes los límites del cliente HTTP.
- Para Symfony, sigue también [api/AGENTS.md](api/AGENTS.md). El aspecto se rige por `web/DESIGN.md`.

Comprobar en `api/`: `vendor/bin/php-cs-fixer check`, `vendor/bin/phpstan analyse`, `php bin/phpunit`. En `web/`: `npm run check`, `npm test`, `npm run build`.

## Antes de programar
- Haz lo que se pide y nada más. Mira cómo está resuelto ya en el repo antes de añadir una dependencia, una capa o una abstracción.
- El porqué de las decisiones está en el repo privado `Isalvan/aether-vault`. Entra por su `INDICE.md`, sigue al índice de este proyecto (`indice/aether-radar.md`) y abre solo la nota que necesites. En el PC y el VPS está clonado junto a los demás repos; en la nube, añádelo a la sesión.
- En dinero, login o datos, pregunta antes a Alvaro qué tiene que pasar en cada situación, con ejemplos. Sus respuestas se apuntan en el vault y cada una tiene un test con su código en el nombre (`RADAR-…-1`). Se escribe el test antes que el código, tiene que fallar primero, y no se borra ni se cambia sin que él cambie la regla.

## Al terminar
- Deja una línea `Decisiones:` en tu último mensaje y en la descripción de la PR, con lo que haya decidido Alvaro, o `Decisiones: ninguna`. Sin ella, la PR sale en rojo.
- Una decisión nueva se apunta en el vault (su `AGENTS.md` dice cómo). Si cambia una regla de este archivo, cámbiala también aquí.
- Conversación, documentación, commits y PRs en español. Commits a nombre de Alvaro, sin `Co-Authored-By`.
- Di qué has probado de verdad y qué no.
