import { prefersReducedMotion } from 'svelte/motion'

// La hoja de estilos anula las animaciones CSS; las de Svelte pasan por aquí.
export function ms(duration: number) {
  return prefersReducedMotion.current ? 0 : duration
}

// El vale de la lista se convierte en el de la ficha. Sin soporte, cambia sin más.
export async function morph(update: () => Promise<void>) {
  if (prefersReducedMotion.current || !document.startViewTransition) return update()
  const transition = document.startViewTransition(update)
  transition.ready.catch(() => {}) // Otra navegación puede saltarse la animación.
  await transition.updateCallbackDone
}
