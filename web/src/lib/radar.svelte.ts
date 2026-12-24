import { ApiError, message, type Client } from './api.ts'
import { closed, hasResult } from './products.ts'
import type { Alert, Product, Session, Wallet } from './types.ts'

export class Radar {
  me = $state.raw<Session>()!
  products = $state.raw<Product[]>([])
  wallets = $state.raw<Wallet[]>([])
  alerts = $state.raw<Alert[]>([])
  unread = $derived(this.alerts.filter(alert => !alert.readAt).length)
  loading = $state(true)
  alertLoading = $state(true)
  walletLoading = $state(false)
  listError = $state('')
  alertError = $state('')
  walletError = $state('')
  checking = $state.raw<string[]>([])
  checkError = $state<Record<string, string>>({})
  toast = $state.raw<{ text: string } | null>(null)
  // La lista entra animada una sola vez, no cada vez que se vuelve a ella.
  shown = false
  // El servidor puede leer idealo: se ofrece poner el enlace o el código de barras.
  idealo = false
  client: Omit<Client, 'config' | 'connect' | 'disconnect'>
  // Solo en una instalación propia: con Aether, Flowt se conecta solo.
  connection: Pick<Client, 'connect' | 'disconnect'> | null
  private controller = new AbortController()
  private listVersion = 0
  private walletVersion = 0
  private alertVersion = 0
  private polls = new Map<string, ReturnType<typeof setTimeout>>()

  constructor(session: Session, connect: (signal: AbortSignal) => Radar['client'] & Partial<Client>, manualFlowt = false) {
    this.me = session
    const client = connect(this.controller.signal)
    this.client = client
    this.connection = manualFlowt ? client as Client : null
  }

  say(text: string) {
    this.toast = { text }
  }

  destroy() {
    this.controller.abort()
    for (const timer of this.polls.values()) clearTimeout(timer)
    this.polls.clear()
  }

  refresh() {
    void this.loadProducts()
    void this.loadAlerts()
    void this.loadWallets()
  }

  async loadProducts() {
    const version = ++this.listVersion
    this.loading = true
    try {
      const rows = await this.client.list()
      if (version !== this.listVersion) return
      this.products = rows
      this.listError = ''
      for (const p of rows) {
        if (!this.me.demo && !closed(p) && (p.url || (this.idealo && p.idealoRef)) && !p.lastCheckedAt && !p.lastError && p.currentPriceMinor === null &&
            Date.now() - Date.parse(p.createdAt) < 60000 && !this.checking.includes(p.id)) {
          this.poll(p)
        }
      }
    } catch (error) {
      if (version === this.listVersion) this.listError = message(error)
    } finally {
      if (version === this.listVersion) this.loading = false
    }
  }

  async loadAlerts(refreshOnChange = false) {
    const version = ++this.alertVersion
    this.alertLoading = true
    try {
      const alerts = await this.client.alerts()
      if (version !== this.alertVersion) return
      if (refreshOnChange && alerts[0]?.id !== this.alerts[0]?.id && !this.loading) void this.loadProducts()
      this.alerts = alerts
      this.alertError = ''
    } catch (error) {
      if (version === this.alertVersion) this.alertError = message(error)
    } finally {
      if (version === this.alertVersion) this.alertLoading = false
    }
  }

  async loadWallets() {
    const version = ++this.walletVersion
    this.walletError = ''
    this.wallets = []
    this.walletLoading = this.me.flowtConnected
    if (!this.me.flowtConnected) return
    try {
      const wallets = await this.client.wallets()
      if (version === this.walletVersion) this.wallets = wallets
    } catch (error) {
      if (version === this.walletVersion) {
        this.walletError = error instanceof ApiError && error.status === 424
          ? 'Flowt no responde. El radar sigue vigilando los precios.' : message(error)
      }
    } finally {
      if (version === this.walletVersion) this.walletLoading = false
    }
  }

  async setConnection(token: string | null) {
    if (token) await this.connection!.connect(token)
    else await this.connection!.disconnect()
    this.me = { ...this.me, flowtConnected: !!token }
    this.refresh()
  }

  async retryFlowt() {
    this.me = await this.client.me()
    this.refresh()
  }

  // Una respuesta de lista anterior a una edición no puede deshacer esa edición.
  update(product: Product) {
    if (closed(product)) this.stopPoll(product.id)
    if (this.loading) void this.loadProducts()
    this.products = this.products.some(p => p.id === product.id)
      ? this.products.map(p => p.id === product.id ? product : p)
      : [product, ...this.products]
  }

  // El producto ya está borrado en el servidor.
  forget(id: string) {
    this.stopPoll(id)
    if (this.loading) void this.loadProducts()
    this.products = this.products.filter(p => p.id !== id)
    void this.loadAlerts()
  }

  private stopPoll(id: string) {
    clearTimeout(this.polls.get(id))
    this.polls.delete(id)
    this.checking = this.checking.filter(key => key !== id)
    delete this.checkError[id]
  }

  // La consulta sigue activa al volver a la lista. Una lectura nueva actualiza
  // el producto completo y, con él, el historial que muestra la ficha.
  poll(product: Product) {
    if (this.controller.signal.aborted) return
    const id = product.id
    this.stopPoll(id)
    this.checking = [...this.checking, id]
    let attempts = 0
    const schedule = () => {
      const timer = setTimeout(async () => {
        try {
          const fresh = await this.client.product(id)
          if (this.polls.get(id) !== timer) return
          if (hasResult(product, fresh)) {
            this.stopPoll(id)
            this.update(fresh)
            void this.loadAlerts()
          } else if (++attempts < 10) {
            schedule()
          } else {
            this.stopPoll(id)
            this.update(fresh)
            this.checkError[id] = 'La tienda tarda en responder. Actualiza la ficha en unos minutos.'
          }
        } catch (error) {
          if (this.polls.get(id) !== timer) return
          this.stopPoll(id)
          this.checkError[id] = message(error)
        }
      }, attempts < 3 ? 2000 : 5000)
      this.polls.set(id, timer)
    }
    schedule()
  }
}
