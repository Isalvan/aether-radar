import { defineConfig, devices } from '@playwright/test'

const radar = process.env.RADAR_URL ?? 'http://radar.aether.test:8080'

export default defineConfig({
  testDir: '.',
  outputDir: 'test-results',
  // El Aether simulado se tira y se levanta para todos a la vez.
  workers: 1,
  fullyParallel: false,
  forbidOnly: !!process.env.CI,
  reporter: 'list',
  use: {
    baseURL: radar,
    locale: 'es-ES',
    trace: 'off',
    // En producción Radar va por https; sin esto el navegador le quitaría cosas como crypto.randomUUID.
    launchOptions: { args: ['--unsafely-treat-insecure-origin-as-secure=' + new URL(radar).origin] },
  },
  projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'] } }],
  webServer: {
    command: 'node aether-falso.mjs',
    url: 'http://127.0.0.1:' + (new URL(process.env.AETHER_URL ?? 'http://api.aether.test:9000').port || '80') + '/pruebas',
    reuseExistingServer: true,
  },
})
