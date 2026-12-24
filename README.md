# Aether Radar

Vigila lo que quieres comprar y te dice cuándo hacerlo: si el precio es bueno de verdad y si te llega el dinero.

![La pantalla principal: arriba, lo que ya puedes comprar; debajo, lo que está en espera y por qué](docs/aether-radar.png)

Arriba sale lo que puedes comprar hoy. Debajo, lo que sigue en espera, con el motivo: falta precio, falta dinero o faltan los dos. Cada ficha tiene su historial de precios.

## Qué hace

- **Lee el precio una vez al día** de los datos que la tienda publica para buscadores (JSON-LD, microdatos y metaetiquetas). Si no está claro, no se lo inventa: te pide que lo apuntes a mano.
- **Decide con su propio historial.** Un precio es bueno si está cerca del mínimo de 90 días y, además, al menos un 5 % por debajo de lo habitual. También puedes fijar tú el precio.
- **Detecta rebajas dudosas.** Compara el «antes» de la tienda con el precio más bajo de los 30 días anteriores a la rebaja, que es el criterio de la directiva europea.
- **Mira tus huchas de [Flowt](https://github.com/Isalvan/flowt)**, solo para leer. Con una cuenta de Aether se conecta solo. Puedes reservar una parte que no quieres tocar.
- **Avisa una vez** cuando algo se puede comprar.
- **Sabe cuándo está agotado.** Si la tienda lo dice, no te lo recomienda aunque el precio sea bueno.
- **Se instala en el móvil.** En Android, comparte un producto desde la tienda con Aether Radar y el enlace llega ya puesto.

## Lo que no hace

- Muchas tiendas grandes bloquean las lecturas automáticas. El radar no intenta saltarse ese bloqueo; en esas, con un token de Apify, puede mirar en [idealo.es](https://www.idealo.es) lo que piden Amazon, MediaMarkt, PcComponentes y Fnac; sin él, el precio va a mano.
- Solo trabaja con euros.
- No apunta la compra en Flowt: el gasto ya entra allí por el correo del banco.

## Cómo está hecho

| Parte | Tecnología |
|---|---|
| API | PHP 8.5, Symfony 8.2, API Platform 5.1, PostgreSQL |
| Trabajo en segundo plano | Messenger (cola en PostgreSQL) y Scheduler |
| Web | Svelte 5, TypeScript, Vite; la gráfica y las ilustraciones son SVG propio |

- `api/src/Pricing`: el análisis del historial. Son clases puras, sin base de datos.
- `api/src/Tracking`: leer tiendas, valorar un producto y las tareas periódicas.
- `api/src/Flowt`: el cliente de Flowt. Usa su servidor MCP porque es la entrada de `aether-backend` que acepta tokens personales.
- `api/src/Aether`: de quién es la sesión y si esa cuenta puede usar Radar.
- `api/src/State`: los *providers* y *processors* de API Platform.
- `api/config/packages/workflow.yaml`: los estados de un producto.
- `web/DESIGN.md`: las reglas visuales de la web.

Tres decisiones de seguridad:

- El servidor visita enlaces que escribe el usuario, así que el cliente HTTP rechaza las redes privadas, otros puertos, las redirecciones que lleven a ellos y las páginas de más de 5 MB.
- El token de Flowt se guarda cifrado con sodium y nunca sale por la API. Los tokens del radar se guardan como hash.
- Cada consulta se filtra por propietario en un único sitio (`api/src/Doctrine/OwnerExtension.php`). Lo ajeno da 404.

## Ponerlo en marcha

```sh
cp .env.example .env   # rellena APP_SECRET y POSTGRES_PASSWORD
docker compose build
docker compose up -d db
docker compose run --rm radar php bin/console doctrine:migrations:migrate -n
docker compose up -d
docker compose exec radar php bin/console radar:account "Tu nombre"
```

Así se entra con un token propio (`AUTH_MODE=token`). Con `AUTH_MODE=aether` se entra con la sesión de Aether: Radar le pregunta de quién es la cookie y si esa cuenta tiene acceso, en cada petición y antes de mirar precios por su cuenta. La demo funciona entera en el navegador.

El último comando enseña tu token de acceso una sola vez. Si lo pierdes, repítelo con el mismo nombre y te da otro. La web queda en http://localhost:8080 y la documentación de la API en http://localhost:8080/api/docs.

Para conectar Flowt, crea un token personal de solo lectura en Aether y pégalo en Ajustes.

## Desarrollo

Hace falta PHP 8.4 o posterior con `pdo_pgsql` y `sodium`, Composer, Node 24 y un PostgreSQL. Pon tu `DATABASE_URL` en `api/.env.local`.

```sh
cd api && composer install && php bin/console doctrine:migrations:migrate -n
php -S localhost:8000 -t public
php bin/console messenger:consume async scheduler_default

cd web && npm ci && npm run dev
```

Pruebas:

```sh
cd api && php bin/phpunit && vendor/bin/phpstan analyse && vendor/bin/php-cs-fixer check
cd web && npm test && npm run check
```

`e2e/` recorre la web en un navegador contra un Aether simulado: `npm ci && npx playwright test`, con Radar en `http://radar.aether.test:8080` (los pasos están en `.github/workflows/ci.yml`).

Para publicarla en el servidor de Aether, [INSTALAR.md](INSTALAR.md).

Los tests que llevan un código en el nombre (`RADAR-LOGIN-1`, `AETHER-ACCESO-3`…) son reglas contestadas por el dueño del proyecto: no se cambian sin cambiar la regla.

Los tests de la API necesitan su base de datos: `php bin/console doctrine:database:create --env=test` y después las migraciones con `--env=test`.

## Licencia

MIT
