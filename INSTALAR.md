# Instalar Radar en el servidor de Aether

Radar va en su propia carpeta y con su propia base de datos. De Aether usa las cuentas, Flowt y el Caddy que tiene el HTTPS. En el servidor no se construye nada.

## 0. Antes

El backend de Aether tiene que estar desplegado con `GET /api/v1/applications/{clave}/access/{usuario}` (PR 138 de aether-backend). Sin él, Radar responde 503 y no entra nadie.

## 1. Descargar el paquete (en tu PC)

Cada vez que GitHub Actions termina bien en `main` deja el paquete `aether-radar-imagen` durante 14 días, con las imágenes, los `compose` y el ejemplo de `.env`:

```bash
gh run download --repo Isalvan/aether-radar --name aether-radar-imagen --dir radar
```

Súbelo a `/opt/aether/radar` en el servidor.

## 2. Configurar

```bash
cd /opt/aether/radar
cp env.produccion.example .env && chmod 600 .env
```

Rellena lo que está vacío y pon en las dos imágenes la versión que dice el fichero `VERSION`.

## 3. Arrancar

```bash
docker load -i aether-radar.tar.gz
docker compose up -d --no-build --wait db
docker compose run --rm radar php bin/console doctrine:migrations:migrate -n
docker compose up -d --no-build --wait
docker compose logs backup           # «Copia radar-….dump.age…»
```

No abre ningún puerto: todavía no se puede entrar desde fuera.

## 4. Darla de alta en Aether

En **Admin · Aplicaciones** del Hub: clave `radar`, nombre `Aether Radar`, dirección `https://radar.aetherhub.es`, activa, para todos y no obligatoria. Con la dirección en el catálogo, el backend ya acepta que Google vuelva a Radar y sus peticiones (CORS).

En `public_config` de esa ficha, `hub_card_url` con `https://radar.aetherhub.es/api/hub-card`, para que el Hub enseñe lo que toca comprar hoy.

Añade `radar.aetherhub.es` a `SANCTUM_STATEFUL_DOMAINS` en `/opt/aether/vps/compose.vps.yml`, que manda sobre la lista de `.env.production`, y recrea solo `app`. Sin la primera línea arrancaría una versión antigua del backend:

```bash
export AETHER_VERSION=$(cat /opt/aether/vps/backend.version)
/opt/aether/vps/dc up -d --no-deps app
```

## 5. Publicar

DNS: un registro `A` de `radar.aetherhub.es` a la misma dirección que `percha.aetherhub.es`. Después, en el Caddyfile de producción:

```caddy
radar.aetherhub.es {
	header Strict-Transport-Security "max-age=31536000"
	reverse_proxy radar:8080
}
```

Hay que reiniciar Caddy, que corta unos segundos todas las webs.

## 6. Comprobar

1. `https://radar.aetherhub.es/healthz` responde bien.
2. Entras con correo y con Google, y **vuelves a Radar**, no a otra app.
3. En Ajustes salen tus huchas de Flowt sin hacer nada.
4. Al quitarte Radar en el Hub, sale el aviso; al devolvértelo, está todo.
5. Añades un producto con su enlace y aparece el precio.

## Actualizar y volver atrás

```bash
docker compose exec backup copiar
docker load -i aether-radar.tar.gz
nano .env                            # la versión nueva en las dos imágenes
docker compose run --rm radar php bin/console doctrine:migrations:migrate -n
docker compose up -d --no-build --wait
```

Para volver atrás, pon la versión anterior y repite la última línea. Si la nueva cambió la base de datos, restaura también la copia.

## Copias de seguridad

Una al arrancar y otra cada 24 horas, cifradas y guardadas 14 días en el volumen `aether-radar_backups`. Están **en el mismo disco**: si se pierde el servidor, se pierden. `docker compose ps` marca `backup` como `unhealthy` si pasan 26 horas sin una buena.

Para restaurar hace falta la clave privada en un fichero, solo mientras dura:

```bash
docker compose exec backup ls /copias
docker compose stop radar worker
docker compose run --rm -v /ruta/clave.txt:/clave:ro restore radar-FECHA.dump.age
docker compose up -d --no-build --wait
rm /ruta/clave.txt
```

Si algo falla antes de terminar, la base de datos no cambia.
