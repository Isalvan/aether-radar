// Antes de pintar nada, para que no haya un destello del otro tema.
try {
  const theme = localStorage.getItem('aether-radar.theme')
  if (theme === 'dark' || theme === 'light') document.documentElement.dataset.theme = theme
} catch { /* Sin almacenamiento manda el sistema. */ }
