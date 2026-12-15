import { defineConfig, devices } from '@playwright/test';
import * as path from 'node:path';

/**
 * Mesure front de la stack de performance (:8082) — hors de la suite
 * normale : le playwright.config.ts racine ne ramasse que les fichiers
 * *.spec.ts / *.test.ts, celui-ci seulement front.perf.ts, sans
 * globalSetup (le peuplement est celui de bin/seed-perf.php).
 *
 *   bin/perf-stack.sh front                       les deux profils
 *   bin/perf-stack.sh front --project=mobile      un seul
 *
 * Profils : « bureau » (Chrome de bureau, réseau et processeur du poste)
 * et « mobile » (viewport de téléphone, processeur ralenti ×4 et réseau
 * « Fast 3G » appliqués par CDP dans front.perf.ts).
 */

const BASE = process.env.PSC_PERF_BASE || 'http://localhost:8082';

export default defineConfig({
  testDir: __dirname,
  testMatch: /front\.perf\.ts$/,
  outputDir: path.resolve(__dirname, '../../.cache/perf/playwright'),
  fullyParallel: false,
  workers: 1,
  retries: 0,
  reporter: [['list']],
  timeout: 10 * 60_000,
  use: {
    baseURL: BASE,
    headless: true,
    video: 'off',
    trace: 'off',
    screenshot: 'off',
    actionTimeout: 30_000,
    navigationTimeout: 60_000,
  },
  projects: [
    {
      name: 'bureau',
      use: { ...devices['Desktop Chrome'], viewport: { width: 1366, height: 768 }, deviceScaleFactor: 1 },
    },
    {
      name: 'mobile',
      // Moteur Chromium imposé : le ralentissement passe par CDP.
      use: { ...devices['Pixel 7'], browserName: 'chromium' },
    },
  ],
});
