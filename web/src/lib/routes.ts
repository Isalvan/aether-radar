export type Page = 'radar' | 'cerrados' | 'avisos' | 'ajustes'

export function route(hash: string): { page: Page, id?: string } {
  const match = /^#producto\/([a-z0-9_-]+)$/i.exec(hash)
  if (match) return { page: 'radar', id: match[1] }
  if (hash === '#cerrados' || hash === '#avisos' || hash === '#ajustes') return { page: hash.slice(1) as Page }
  return { page: 'radar' }
}

export function detailLink(id: string) {
  return '#producto/' + encodeURIComponent(id)
}
