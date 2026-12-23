// Un Aether de mentira para las pruebas: sesiones, aplicaciones, Google, tokens y el MCP de Flowt.
// Todo vive en memoria y se cambia desde /pruebas. No sirve para nada más.
import { createServer } from 'node:http'
import { randomBytes, randomUUID } from 'node:crypto'

const url = new URL(process.env.AETHER_URL ?? 'http://api.aether.test:9000')
const radar = new URL(process.env.RADAR_URL ?? 'http://radar.aether.test:8080').origin
const dominio = '.' + url.hostname.split('.').slice(1).join('.')
const SESION = 'aetherbackend-session'
const DIA = 86400000

const usuarios = new Map() // id → { id, name, email, password, apps, huchas }
const sesiones = new Map() // valor de la cookie → { usuario: id | null, xsrf }
const tokens = new Map() // id → { usuario, valor, caduca }
let siguiente = 1
let caidas = new Set()
let google = {}

function json(res, status, datos) {
  if (datos === undefined) return res.writeHead(status).end()
  res.writeHead(status, { 'Content-Type': 'application/json' }).end(JSON.stringify(datos))
}

function abrir(usuario) {
  const id = 'sesion-' + randomBytes(16).toString('base64')
  const sesion = { id, usuario, xsrf: 'xsrf-' + randomBytes(16).toString('base64') }
  sesiones.set(id, sesion)
  return sesion
}

function darCookies(res, sesion) {
  const comunes = '; Path=/; Domain=' + dominio + '; Max-Age=604800; SameSite=Lax'
  res.setHeader('Set-Cookie', [
    'XSRF-TOKEN=' + encodeURIComponent(sesion.xsrf) + comunes,
    SESION + '=' + encodeURIComponent(sesion.id) + comunes + '; HttpOnly',
  ])
}

function sesionDe(req) {
  for (const parte of (req.headers.cookie ?? '').split(';')) {
    const [nombre, ...valor] = parte.trim().split('=')
    if (nombre === SESION) return sesiones.get(decodeURIComponent(valor.join('=')))
  }
}

const datosDe = usuario => ({ id: usuario.id, name: usuario.name, email: usuario.email, status: 'active', role: 'user' })

function volverDeGoogle(req, res, busqueda) {
  const pedida = busqueda.get('return') ?? ''
  // Aether solo vuelve a direcciones conocidas; con cualquier otra acaba en el Hub.
  const destino = pedida.replace(/\/$/, '') === radar ? pedida : url.protocol + '//hub' + dominio + ':' + url.port + '/hub'
  const usuario = usuarios.get(google.usuario)
  const consulta = google.error || !usuario || busqueda.get('intent') !== 'login'
    ? { google: 'error', action: 'login', code: google.error ?? 'not_allowed' }
    : { google: 'ok', action: 'login' }
  if (consulta.google === 'ok') darCookies(res, abrir(usuario.id))
  res.writeHead(302, { Location: destino + '?' + new URLSearchParams(consulta) }).end()
}

function crearToken(res, usuario, datos) {
  if (!usuario.apps.includes(datos.application) || !['flowt', 'zenith'].includes(datos.application)) {
    return json(res, 403, { message: 'No tienes acceso a esta aplicación.' })
  }
  const dias = datos.expires_in_days ?? 90
  const vivos = [...tokens.values()].filter(token => token.usuario === usuario.id)
  if (!datos.name || dias < 1 || dias > 90 || vivos.length >= 10) {
    return json(res, 422, { message: 'Datos no válidos o demasiados tokens.', errors: { name: ['No se puede crear.'] } })
  }
  const id = String(siguiente++)
  const token = { usuario: usuario.id, valor: id + '|' + randomBytes(24).toString('hex'), caduca: Date.now() + dias * DIA }
  tokens.set(id, token)
  json(res, 201, { data: {
    id, name: datos.name, application: datos.application, write: datos.write ?? false,
    created_at: new Date().toISOString(), expires_at: new Date(token.caduca).toISOString(), last_used_at: null, token: token.valor,
  } })
}

function flowt(req, res, datos) {
  const valor = (req.headers.authorization ?? '').replace(/^Bearer /, '')
  const token = [...tokens.values()].find(token => token.valor === valor && token.caduca > Date.now())
  const usuario = usuarios.get(token?.usuario)
  if (!usuario) return json(res, 401, { message: 'Unauthenticated.' })
  if (!usuario.apps.includes('flowt')) return json(res, 403, { message: 'No tienes acceso a esta aplicación.' })
  if (datos.method !== 'tools/call' || datos.params?.name !== 'list_huchas') {
    return json(res, 200, { jsonrpc: '2.0', id: datos.id ?? null, error: { code: -32601, message: 'Method not found' } })
  }
  const items = usuario.huchas.map(hucha => ({ activa: true, es_interno: false, ...hucha }))
  json(res, 200, { jsonrpc: '2.0', id: datos.id, result: { content: [{ type: 'text', text: JSON.stringify({ items }) }], isError: false } })
}

// { usuario: {…} } crea o cambia una cuenta y la devuelve; { caducar: id } cierra sus sesiones;
// { caidas: ['aether' | 'flowt'] } deja de responder; { google: { usuario: id } | { error: código } } elige qué pasa al volver.
function pruebas(res, datos) {
  if (datos.usuario) {
    const id = datos.usuario.id ?? randomUUID()
    const usuario = {
      id, name: 'Ana', email: id + '@aether.test', password: 'clave-' + id, apps: ['flowt', 'radar'],
      huchas: [{ id: 'h1', nombre: 'Caprichos', saldo_acumulado: 320 }, { id: 'h2', nombre: 'Casa', saldo_acumulado: 150.5 }],
      ...usuarios.get(id), ...datos.usuario,
    }
    usuarios.set(id, usuario)
    return json(res, 200, usuario)
  }
  if (datos.caducar) for (const [valor, sesion] of sesiones) if (sesion.usuario === datos.caducar) sesiones.delete(valor)
  if (datos.caidas) caidas = new Set(datos.caidas)
  if (datos.google) google = datos.google
  json(res, 200, { ok: true })
}

function atender(req, res, datos) {
  const { pathname, searchParams } = new URL(req.url, url)
  const ruta = req.method + ' ' + pathname
  if (ruta === 'POST /pruebas') return pruebas(res, datos)
  if (ruta === 'GET /pruebas') {
    const id = searchParams.get('usuario')
    return json(res, 200, {
      sesiones: [...sesiones.values()].filter(sesion => sesion.usuario === id).length,
      tokens: [...tokens.values()].filter(token => token.usuario === id).length,
    })
  }
  if (pathname === '/hub') return res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' }).end('<h1>Hub</h1>')
  if (caidas.has(pathname === '/mcp/flowt' ? 'flowt' : 'aether')) return req.socket.destroy()
  if (ruta === 'POST /mcp/flowt') return flowt(req, res, datos)

  if (req.headers.origin === radar) {
    res.setHeader('Access-Control-Allow-Origin', radar)
    res.setHeader('Access-Control-Allow-Credentials', 'true')
    res.setHeader('Vary', 'Origin')
  }
  if (req.method === 'OPTIONS') {
    res.setHeader('Access-Control-Allow-Methods', 'GET, POST, PUT, PATCH, DELETE')
    res.setHeader('Access-Control-Allow-Headers', req.headers['access-control-request-headers'] ?? '')
    return json(res, 204)
  }

  // Lo pregunta el servidor de Radar, sin cookie.
  const preguntado = /^\/api\/v1\/applications\/([^/]+)\/access\/([^/]+)$/.exec(pathname)
  if (req.method === 'GET' && preguntado) {
    const [, clave, id] = preguntado
    return json(res, 200, { access: usuarios.get(id)?.apps.includes(clave) ?? false })
  }
  if (ruta === 'GET /api/v1/auth/google/redirect') return volverDeGoogle(req, res, searchParams)
  const sesion = sesionDe(req)
  if (ruta === 'GET /sanctum/csrf-cookie') {
    darCookies(res, sesion ?? abrir(null))
    return json(res, 204)
  }
  if (req.method !== 'GET' && (!sesion || req.headers['x-xsrf-token'] !== sesion.xsrf || req.headers.origin !== radar)) {
    return json(res, 419, { message: 'CSRF token mismatch.' })
  }
  if (ruta === 'POST /api/v1/auth/login') {
    const email = String(datos.email ?? '').trim().toLowerCase()
    const usuario = [...usuarios.values()].find(usuario => usuario.email === email && usuario.password === datos.password)
    if (!usuario) return json(res, 422, { message: 'Las credenciales no son válidas.', errors: { email: ['Las credenciales no son válidas.'] } })
    sesiones.delete(sesion.id)
    darCookies(res, abrir(usuario.id))
    return json(res, 200, { user: datosDe(usuario) })
  }

  const usuario = usuarios.get(sesion?.usuario)
  if (!usuario) return json(res, 401, { message: 'Unauthenticated.' })
  if (ruta === 'GET /api/v1/auth/me') {
    darCookies(res, sesion)
    return json(res, 200, { user: datosDe(usuario) })
  }
  if (ruta === 'POST /api/v1/auth/logout') {
    sesiones.delete(sesion.id)
    darCookies(res, abrir(null))
    return json(res, 204)
  }
  if (ruta === 'POST /api/v1/account/mcp-tokens') return crearToken(res, usuario, datos)
  const id = /^\/api\/v1\/account\/mcp-tokens\/([^/]+)$/.exec(pathname)?.[1]
  if (req.method === 'DELETE' && id) {
    if (tokens.get(id)?.usuario !== usuario.id) return json(res, 404, { message: 'El token no existe.' })
    tokens.delete(id)
    return json(res, 204)
  }
  json(res, 404, { message: 'Not Found' })
}

createServer(async (req, res) => {
  try {
    let cuerpo = ''
    for await (const trozo of req) cuerpo += trozo
    atender(req, res, cuerpo ? JSON.parse(cuerpo) : {})
  } catch (error) {
    if (!res.headersSent) json(res, 400, { message: String(error) })
  }
}).listen(Number(url.port || 80), () => console.log('Aether simulado en ' + url.origin))
