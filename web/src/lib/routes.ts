export type Page = 'radar' | 'cerrados' | 'avisos' | 'ajustes'

export function route(hash: string): { page: Page, id?: string } {
  const match = /^#producto\/([a-z0-9_-]+)$/i.exec(hash)
  if (match) return { page: 'radar', id: match[1] }
  if (hash === '#cerrados' || hash === '#avisos' || hash === '#ajustes') return { page: hash.slice(1) as Page }
  return { page: 'radar' }
}

// Al compartir desde una tienda, Android suele mandar el enlace dentro del texto.
export function sharedLink(search: string) {
  const params = new URLSearchParams(search)
  for (const key of ['url', 'text', 'title']) {
    const link = /https?:\/\/\S+/i.exec(params.get(key) ?? '')
    if (!link) continue
    const url = link[0].replace(/[.,;:!?'"»”)\]]+$/, '')
    // El paréntesis final solo es del enlace si se abrió dentro de él.
    return url.includes('(') && link[0].startsWith(url + ')') ? url + ')' : url
  }
  return ''
}

export function detailLink(id: string) {
  return '#producto/' + encodeURIComponent(id)
}
