import { expect, test, type BrowserContext, type Page, type Request } from '@playwright/test'

const RADAR = new URL(process.env.RADAR_URL ?? 'http://radar.aether.test:8080').origin
const AETHER = new URL(process.env.AETHER_URL ?? 'http://api.aether.test:9000').origin
const SESION = 'aetherbackend-session'

interface Usuario { id: string, name: string, email: string, password: string }
type Entrada = (page: Page, usuario: Usuario) => Promise<void>

async function pruebas(datos: object) {
  const respuesta = await fetch(AETHER + '/pruebas', { method: 'POST', body: JSON.stringify(datos) })
  expect(respuesta.ok).toBe(true)
  return respuesta.json()
}

// Cada test estrena cuenta: en Radar no hay nada suyo de antes.
const nuevoUsuario = (datos: object = {}): Promise<Usuario> => pruebas({ usuario: datos })

async function estado(usuario: Usuario): Promise<{ sesiones: number, tokens: number }> {
  return (await fetch(AETHER + '/pruebas?usuario=' + usuario.id)).json()
}

const menu = (page: Page) => page.getByRole('navigation', { name: 'Principal' })
const irA = (page: Page, seccion: string) => menu(page).getByRole('link', { name: seccion }).click()
const titulo = (page: Page, nombre: string | RegExp) => page.getByRole('heading', { level: 1, name: nombre })

async function enPortada(page: Page) {
  await expect(page.getByRole('button', { name: 'Probar la demo' })).toBeVisible()
  await expect(page.getByRole('button', { name: 'Entrar', exact: true })).toBeVisible()
  await expect(menu(page)).toBeHidden()
}

async function dentro(page: Page) {
  await expect(menu(page)).toBeVisible()
  await expect(page.getByRole('heading', { level: 1 })).toBeVisible()
  expect(new URL(page.url()).origin).toBe(RADAR)
}

async function abrirEntrar(page: Page) {
  await page.getByRole('button', { name: 'Entrar', exact: true }).click()
  const dialogo = page.getByRole('dialog', { name: 'Entrar' })
  await expect(dialogo).toBeVisible()
  return dialogo
}

async function escribirCorreo(page: Page, correo: string, clave: string) {
  const dialogo = page.getByRole('dialog', { name: 'Entrar' })
  await dialogo.getByLabel('Correo de Aether').fill(correo)
  await dialogo.getByLabel('Contraseña', { exact: true }).fill(clave)
  await dialogo.getByRole('button', { name: 'Entrar', exact: true }).click()
}

const conCorreo: Entrada = async (page, usuario) => {
  await abrirEntrar(page)
  await escribirCorreo(page, usuario.email, usuario.password)
}

const conGoogle: Entrada = async (page, usuario) => {
  await pruebas({ google: { usuario: usuario.id } })
  await (await abrirEntrar(page)).getByRole('link', { name: 'Entrar con Google' }).click()
}

const entradas: [string, Entrada][] = [['correo', conCorreo], ['Google', conGoogle]]

// Lo mismo que entrar en Flowt o en el Hub: la sesión se abre en Aether, sin pasar por Radar.
async function sesionEnOtraApp(context: BrowserContext, usuario: Usuario) {
  await context.request.get(AETHER + '/sanctum/csrf-cookie')
  const xsrf = (await context.cookies()).find(cookie => cookie.name === 'XSRF-TOKEN')!
  const respuesta = await context.request.post(AETHER + '/api/v1/auth/login', {
    headers: { 'X-XSRF-TOKEN': decodeURIComponent(xsrf.value), Origin: RADAR },
    data: { email: usuario.email, password: usuario.password },
  })
  expect(respuesta.status()).toBe(200)
}

async function abrirConSesion(page: Page, usuario: Usuario, ruta = '/') {
  await sesionEnOtraApp(page.context(), usuario)
  await page.goto(ruta)
  await dentro(page)
}

// Aether la olvida y el navegador también: es lo que pasa cuando se acaba el plazo de la cookie.
async function caducarSesion(page: Page, usuario: Usuario) {
  await pruebas({ caducar: usuario.id })
  await page.context().clearCookies()
}

async function anadirAMano(page: Page, nombre: string, precio: string, objetivo = '') {
  await page.getByRole('button', { name: 'Añadir', exact: true }).click()
  const dialogo = page.getByRole('dialog', { name: 'Añadir producto' })
  await expect(dialogo).toBeVisible()
  // En la demo puede que sea la única forma y no haya nada que elegir.
  const aMano = dialogo.getByRole('button', { name: 'A mano' })
  if (await aMano.isVisible()) await aMano.click()
  await dialogo.getByLabel('Nombre').fill(nombre)
  await dialogo.getByLabel('Precio actual (€)').fill(precio)
  await dialogo.getByLabel('Precio objetivo (€)').fill(objetivo)
  await dialogo.getByRole('button', { name: 'Añadir al radar' }).click()
  await expect(titulo(page, nombre)).toBeVisible()
}

test.beforeEach(() => pruebas({ caidas: [], google: {} }))
test.afterAll(() => pruebas({ caidas: [], google: {} }))

for (const [nombre, entrar] of entradas) {
  test('RADAR-LOGIN-1: al entrar con ' + nombre + ' vuelves a Radar', async ({ page }) => {
    const usuario = await nuevoUsuario({ name: 'Lola' })
    const visitas: string[] = []
    page.on('framenavigated', frame => { if (frame === page.mainFrame()) visitas.push(new URL(frame.url()).origin) })
    await page.goto('/')
    await enPortada(page)
    await entrar(page, usuario)
    await dentro(page)
    expect([...new Set(visitas)]).toEqual([RADAR])
    await irA(page, 'Ajustes')
    await expect(titulo(page, 'Ajustes')).toBeVisible()
    await expect(page.getByText('Lola')).toBeVisible()
    await page.reload()
    await dentro(page)
  })

  test('RADAR-LOGIN-2: con ' + nombre + ' y sin acceso a Radar se explica y se enlaza el Hub', async ({ page }) => {
    const usuario = await nuevoUsuario({ apps: ['flowt'] })
    await page.goto('/')
    await entrar(page, usuario)
    await expect(page.getByText(/no tiene acceso/i).first()).toBeVisible()
    const hub = (await (await page.request.get('/api/config')).json()).aetherHubUrl
    const enlace = page.getByRole('link', { name: 'Abrir el Hub' })
    await expect(enlace).toBeVisible()
    expect(await enlace.evaluate((a: HTMLAnchorElement) => a.href)).toBe(new URL(hub).href)
    await expect(menu(page)).toBeHidden()
  })

  test('RADAR-LOGIN-3: si caduca la sesión en un producto, al entrar con ' + nombre + ' sigues en él', async ({ page }) => {
    const usuario = await nuevoUsuario()
    await abrirConSesion(page, usuario)
    await anadirAMano(page, 'Silla de roble', '90')
    const pantalla = new URL(page.url()).hash
    expect(pantalla).toMatch(/^#producto\//)

    await caducarSesion(page, usuario)
    await page.getByRole('button', { name: 'Apuntar precio' }).click()
    await page.getByLabel('Nuevo precio (€)').fill('85')
    await page.getByRole('button', { name: 'Guardar precio' }).click()
    await expect(page.getByText(/La sesión ha caducado/)).toBeVisible()
    await enPortada(page)

    await entrar(page, usuario)
    await expect(titulo(page, 'Silla de roble')).toBeVisible()
    await expect.poll(() => new URL(page.url()).hash).toBe(pantalla)
  })

  test('RADAR-LOGIN-3: si caduca la sesión en Avisos, al entrar con ' + nombre + ' sigues en Avisos', async ({ page }) => {
    const usuario = await nuevoUsuario()
    await abrirConSesion(page, usuario)
    await anadirAMano(page, 'Silla de roble', '90', '95')
    await irA(page, 'Avisos')
    await expect(titulo(page, 'Avisos')).toBeVisible()

    const leidos = page.getByRole('button', { name: 'Marcar todos como leídos' })
    await expect(leidos).toBeVisible()
    await caducarSesion(page, usuario)
    await leidos.click()
    await expect(page.getByText(/La sesión ha caducado/)).toBeVisible()
    await enPortada(page)

    await entrar(page, usuario)
    await expect(titulo(page, 'Avisos')).toBeVisible()
    await expect.poll(() => new URL(page.url()).hash).toBe('#avisos')
    await expect(leidos).toBeVisible()
  })

  test('RADAR-LOGIN-4: un enlace compartido sigue ahí después de entrar con ' + nombre, async ({ page }) => {
    const usuario = await nuevoUsuario()
    const enlace = 'https://www.tienda.example/cascos?color=azul&talla=2'
    await page.goto('/?url=' + encodeURIComponent(enlace))
    await enPortada(page)
    await entrar(page, usuario)
    const dialogo = page.getByRole('dialog', { name: 'Añadir producto' })
    await expect(dialogo).toBeVisible()
    await expect(dialogo.getByLabel('Enlace de la tienda')).toHaveValue(enlace)
    expect(new URL(page.url()).origin).toBe(RADAR)
  })
}

test('RADAR-LOGIN-2: con la sesión de otra app y sin acceso a Radar sale el mismo aviso', async ({ page }) => {
  const usuario = await nuevoUsuario({ apps: ['flowt'] })
  await sesionEnOtraApp(page.context(), usuario)
  await page.goto('/')
  await expect(page.getByText(/no tiene acceso/i).first()).toBeVisible()
  await expect(page.getByRole('link', { name: 'Abrir el Hub' })).toBeVisible()
  await expect(menu(page)).toBeHidden()
})

test('RADAR-LOGIN-4: un enlace compartido dentro de un texto tampoco se pierde', async ({ page }) => {
  const usuario = await nuevoUsuario()
  await page.goto('/?text=' + encodeURIComponent('Mira esto: https://tienda.example/cascos'))
  await enPortada(page)
  await conCorreo(page, usuario)
  const dialogo = page.getByRole('dialog', { name: 'Añadir producto' })
  await expect(dialogo.getByLabel('Enlace de la tienda')).toHaveValue('https://tienda.example/cascos')
})

test('RADAR-LOGIN-5: no se puede entrar con un token', async ({ page }) => {
  const conToken: string[] = []
  page.on('request', peticion => { if (peticion.headers().authorization) conToken.push(peticion.url()) })
  await page.addInitScript(() => localStorage.setItem('aether-radar.token', 'radar_de-antes'))
  await page.goto('/')
  await enPortada(page)
  await expect(page.getByRole('button', { name: /token/i })).toHaveCount(0)
  const dialogo = await abrirEntrar(page)
  await expect(dialogo.getByLabel('Correo de Aether')).toBeVisible()
  await expect(dialogo.getByLabel('Contraseña', { exact: true })).toBeVisible()
  await expect(dialogo.getByRole('link', { name: 'Entrar con Google' })).toBeVisible()
  await expect(page.getByText(/token/i)).toHaveCount(0)
  await expect(page.getByLabel(/token/i)).toHaveCount(0)
  expect(conToken).toEqual([])
  const respuesta = await page.request.get('/api/me', { headers: { Authorization: 'Bearer radar_de-antes' } })
  expect(respuesta.status()).toBe(401)
})

test('AETHER-ACCESO-1: una cuenta de Aether entra sin darse de alta en Radar', async ({ page }) => {
  const usuario = await nuevoUsuario()
  await page.goto('/')
  await conCorreo(page, usuario)
  await dentro(page)
})

test('AETHER-ACCESO-3 y AETHER-ACCESO-2: al quitar el acceso con Radar abierto se corta, y al devolverlo está todo', async ({ page }) => {
  const usuario = await nuevoUsuario()
  const enVuelo = new Set<Request>()
  page.on('request', peticion => { if (new URL(peticion.url()).pathname.startsWith('/api/')) enVuelo.add(peticion) })
  page.on('requestfinished', peticion => enVuelo.delete(peticion))
  page.on('requestfailed', peticion => enVuelo.delete(peticion))
  await abrirConSesion(page, usuario)
  // La ficha pide su historial al abrirse, ya con el nombre en pantalla.
  const historial = page.waitForResponse(respuesta => new URL(respuesta.url()).pathname.endsWith('/prices'))
  await anadirAMano(page, 'Silla de roble', '90')
  const pantalla = new URL(page.url()).hash
  // Lo que la web pide sola tiene que haber acabado: si llega sin acceso, corta antes del intento de guardar.
  await historial
  await expect.poll(() => enVuelo.size).toBe(0)

  await pruebas({ usuario: { id: usuario.id, apps: ['flowt'] } })
  // Lo más que Radar puede recordar un acceso.
  await page.waitForTimeout(2100)
  await page.getByRole('button', { name: 'Apuntar precio' }).click()
  await page.getByLabel('Nuevo precio (€)').fill('85')
  await page.getByRole('button', { name: 'Guardar precio' }).click()
  await expect(page.getByText(/no tiene acceso/i).first()).toBeVisible()
  await expect(page.getByRole('link', { name: 'Abrir el Hub' })).toBeVisible()
  await expect(menu(page)).toBeHidden()

  await pruebas({ usuario: { id: usuario.id, apps: ['flowt', 'radar'] } })
  await page.waitForTimeout(2100)
  await page.goto('/' + pantalla)
  await expect(titulo(page, 'Silla de roble')).toBeVisible()
  await expect(page.getByText(/90\s*€/).first()).toBeVisible()
  await expect(page.getByText(/85\s*€/)).toHaveCount(0)
})

test('RADAR-LOGIN-7: otra persona no ve tus productos, ni con la dirección', async ({ page }) => {
  const ana = await nuevoUsuario()
  await abrirConSesion(page, ana)
  await anadirAMano(page, 'Silla de roble', '90', '95')
  const pantalla = new URL(page.url()).hash
  await irA(page, 'Ajustes')
  await page.getByRole('button', { name: 'Cerrar sesión' }).click()
  await enPortada(page)

  await abrirConSesion(page, await nuevoUsuario({ name: 'Eva' }))
  for (const seccion of ['Mi radar', 'Avisos', 'Cerrados']) {
    await irA(page, seccion)
    await expect(titulo(page, seccion === 'Mi radar' ? /.+/ : seccion)).toBeVisible()
    await page.waitForLoadState('networkidle')
    await expect(page.getByText('Silla de roble')).toHaveCount(0)
  }
  await page.goto('/' + pantalla)
  await page.waitForLoadState('networkidle')
  await expect(page.getByText('Silla de roble')).toHaveCount(0)
})

test('AETHER-SESION-1: con la sesión abierta en otra app, Radar se abre sin pedir nada', async ({ page }) => {
  const usuario = await nuevoUsuario({ name: 'Lola' })
  await sesionEnOtraApp(page.context(), usuario)
  await page.goto('/#ajustes')
  await expect(titulo(page, 'Ajustes')).toBeVisible()
  await expect(page.getByText('Lola')).toBeVisible()
  await expect(page.getByRole('button', { name: 'Entrar', exact: true })).toHaveCount(0)
  await expect(page.getByRole('dialog')).toHaveCount(0)
})

test('AETHER-SESION-2: cerrar sesión en Radar la cierra en todas las apps', async ({ page, playwright }) => {
  const usuario = await nuevoUsuario()
  await abrirConSesion(page, usuario)
  const cookie = (await page.context().cookies()).find(cookie => cookie.name === SESION)!
  const otraApp = await playwright.request.newContext({ extraHTTPHeaders: { Cookie: SESION + '=' + cookie.value } })
  expect((await otraApp.get(AETHER + '/api/v1/auth/me')).status()).toBe(200)

  await irA(page, 'Ajustes')
  await page.getByRole('button', { name: 'Cerrar sesión' }).click()
  await enPortada(page)
  expect((await otraApp.get(AETHER + '/api/v1/auth/me')).status()).toBe(401)
  expect((await estado(usuario)).sesiones).toBe(0)
  await otraApp.dispose()

  await page.reload()
  await enPortada(page)
})

test('AETHER-CONEXIONES-1: las huchas de Flowt salen solas, sin nada que conectar', async ({ page }) => {
  const usuario = await nuevoUsuario()
  await page.goto('/')
  await conCorreo(page, usuario)
  await dentro(page)
  await irA(page, 'Ajustes')
  await expect(page.getByText('Caprichos')).toBeVisible()
  await expect(page.getByText(/320\s*€/)).toBeVisible()
  await expect(page.getByText(/150,50\s*€/)).toBeVisible()
  await expect(page.getByRole('button', { name: /conectar/i })).toHaveCount(0)
  await expect(page.getByLabel(/token/i)).toHaveCount(0)
  expect((await estado(usuario)).tokens).toBe(1)
})

test('AETHER-CONEXIONES-1: sin Flowt se dice que no está conectado y Radar funciona', async ({ page }) => {
  const usuario = await nuevoUsuario({ apps: ['radar'] })
  await abrirConSesion(page, usuario)
  await irA(page, 'Ajustes')
  await expect(page.getByText(/no está conectad/i)).toBeVisible()
  await expect(page.getByRole('button', { name: /conectar/i })).toHaveCount(0)
  await expect(page.getByLabel(/token/i)).toHaveCount(0)
  await anadirAMano(page, 'Silla de roble', '90')
})

test('AETHER-DEMO-1: la demo funciona entera en el navegador, sin pedir nada al servidor', async ({ page }) => {
  test.slow()
  const peticiones: Request[] = []
  page.on('request', peticion => peticiones.push(peticion))
  const ruta = (peticion: Request) => peticion.method() + ' ' + new URL(peticion.url()).pathname
  // Trozos de la propia web sí puede pedir; datos, no.
  const comprobar = (desde: number) => {
    const datos = peticiones.slice(desde).filter(peticion => {
      const url = new URL(peticion.url())
      return /^https?:$/.test(url.protocol) && (url.origin !== RADAR || url.pathname.startsWith('/api') || peticion.method() !== 'GET')
    })
    expect(datos.map(ruta), 'Usar la demo no puede pedir ni mandar datos.').toEqual([])
  }

  await page.goto('/', { waitUntil: 'networkidle' })
  let cargada = peticiones.length
  await page.getByRole('button', { name: 'Probar la demo' }).click()
  await dentro(page)

  await page.getByRole('link', { name: /Auriculares con cancelación de ruido/ }).click()
  await expect(titulo(page, 'Auriculares con cancelación de ruido')).toBeVisible()
  await expect(page.getByText(/Está a 279\s*€ y en Caprichos tienes 320\s*€/)).toBeVisible()

  await anadirAMano(page, 'Silla de roble', '90', '95')
  await page.getByRole('button', { name: 'Editar' }).click()
  const editar = page.getByRole('dialog', { name: 'Editar producto' })
  await editar.getByLabel('Precio objetivo (€)').fill('80')
  await editar.getByRole('button', { name: 'Guardar cambios' }).click()
  await expect(page.getByText(/Espera a que baje de 90\s*€ a 80\s*€/)).toBeVisible()

  await page.getByRole('button', { name: 'Ya comprado' }).click()
  await page.getByLabel('¿Cuánto pagaste? (€)').fill('85')
  await page.getByRole('button', { name: 'Guardar compra' }).click()
  await expect(page.getByRole('heading', { name: 'Comprado', exact: true })).toBeVisible()
  await page.getByRole('button', { name: 'Volver a vigilar' }).click()
  await page.getByRole('button', { name: 'Descartar' }).click()
  await page.getByRole('dialog', { name: '¿Descartar producto?' }).getByRole('button', { name: 'Descartar' }).click()
  await expect(page.getByRole('heading', { name: 'Descartado', exact: true })).toBeVisible()

  await irA(page, 'Mi radar')
  await page.getByRole('link', { name: /Teclado mecánico/ }).click()
  await page.getByRole('button', { name: 'Borrar producto' }).click()
  await page.getByRole('button', { name: 'Borrar definitivamente' }).click()
  await expect(page.getByRole('link', { name: /Robot aspirador/ })).toBeVisible()
  await expect(page.getByRole('link', { name: /Teclado mecánico/ })).toHaveCount(0)

  await irA(page, 'Avisos')
  await page.getByRole('button', { name: 'Marcar todos como leídos' }).click()
  await expect(page.getByRole('button', { name: 'Marcar todos como leídos' })).toHaveCount(0)
  await irA(page, 'Cerrados')
  await expect(page.getByRole('link', { name: /Silla de roble/ })).toBeVisible()
  await page.waitForLoadState('networkidle')
  comprobar(cargada)

  await page.reload({ waitUntil: 'networkidle' })
  cargada = peticiones.length
  // Puede seguir dentro de la demo o pedir que se abra otra vez; lo hecho no se pierde.
  const probar = page.getByRole('button', { name: 'Probar la demo' })
  await expect(menu(page).or(probar)).toBeVisible()
  if (await probar.isVisible()) await probar.click()
  await irA(page, 'Cerrados')
  await expect(page.getByRole('link', { name: /Silla de roble/ })).toBeVisible()
  await irA(page, 'Mi radar')
  await expect(page.getByRole('link', { name: /Robot aspirador/ })).toBeVisible()
  await expect(page.getByRole('link', { name: /Teclado mecánico/ })).toHaveCount(0)

  await irA(page, 'Ajustes')
  await expect(page.getByText('Tecnología')).toBeVisible()
  await page.getByRole('button', { name: 'Cerrar sesión' }).click()
  await enPortada(page)
  comprobar(cargada)

  const api = peticiones.map(ruta).filter(peticion => peticion.includes(' /api'))
  expect(api.filter(peticion => !['GET /api/config', 'GET /api/me'].includes(peticion))).toEqual([])
  expect(peticiones.filter(peticion => !['GET', 'HEAD'].includes(peticion.method())).map(ruta)).toEqual([])
})

test('con el correo o la contraseña mal se avisa y se puede volver a probar', async ({ page }) => {
  const usuario = await nuevoUsuario()
  await page.goto('/')
  const dialogo = await abrirEntrar(page)
  for (const [correo, clave] of [[usuario.email, 'otra-clave'], ['nadie-' + usuario.email, usuario.password]] as const) {
    const respuesta = page.waitForResponse(AETHER + '/api/v1/auth/login')
    await escribirCorreo(page, correo, clave)
    expect((await respuesta).status()).toBe(422)
    await expect(dialogo.getByText('El correo o la contraseña no son correctos.')).toBeVisible()
  }
  await escribirCorreo(page, usuario.email, usuario.password)
  await dentro(page)
})

test('si Google falla se avisa en la portada', async ({ page }) => {
  await pruebas({ google: { error: 'not_allowed' } })
  await page.goto('/')
  await (await abrirEntrar(page)).getByRole('link', { name: 'Entrar con Google' }).click()
  await enPortada(page)
  await expect(page.getByRole('alert').filter({ hasText: /\S/ })).toBeVisible()
  expect(new URL(page.url()).origin).toBe(RADAR)
})

test('si Aether no responde al cerrar sesión, se queda dentro y avisa', async ({ page }) => {
  const usuario = await nuevoUsuario()
  await abrirConSesion(page, usuario)
  await irA(page, 'Ajustes')
  await expect(page.getByText('Caprichos')).toBeVisible()
  await pruebas({ caidas: ['aether'] })
  await page.getByRole('button', { name: 'Cerrar sesión' }).click()
  await expect(page.getByRole('alert').or(page.getByRole('status')).filter({ hasText: /\S/ }).first()).toBeVisible()
  await expect(titulo(page, 'Ajustes')).toBeVisible()
  await expect(menu(page)).toBeVisible()

  await pruebas({ caidas: [] })
  expect((await estado(usuario)).sesiones).toBe(1)
  await page.getByRole('button', { name: 'Cerrar sesión' }).click()
  await enPortada(page)
  expect((await estado(usuario)).sesiones).toBe(0)
})
