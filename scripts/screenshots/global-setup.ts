/**
 * globalSetup Playwright — prépare l'état de départ des captures d'écran de
 * la documentation administrateur en exécutant bin/seed-docs-screenshots.php
 * via WP-CLI dans le conteneur WordPress.
 *
 * Même mécanique que playwright/global-setup.ts (podman/docker exec de
 * WP-CLI, cf. son doc-block pour le détail), simplifiée : un seul profil,
 * pas de sélection de projet.
 */

import { mkdirSync, writeFileSync } from 'node:fs';
import * as path from 'node:path';
import { ensureWpCli, runSeed as runSeedCommand } from '../../helpers/wp-cli';

const ROOT = path.resolve(__dirname, '..', '..');
const OUT_DIR = path.join(ROOT, '.playwright');
export const SEED_RESULT_FILE = path.join(OUT_DIR, 'seed.screenshots.json');

export interface DocsScreenshotsSeedResult {
  parent_email: string;
  parent_id: number;
  noe_id: number;
  alma_id: number;
  sophie_id: number;
  request_email: string;
  year_id: number;
  year_key: string;
  next_year_id: number;
  next_week: string;
  invoice_mois_envoye: string;
  invoice_mois_a_envoyer: string;
  form_page_url: string;
}

function runSeed(): DocsScreenshotsSeedResult {
  return runSeedCommand<DocsScreenshotsSeedResult>('seed-docs-screenshots');
}

export default async function globalSetup(): Promise<void> {
  mkdirSync(OUT_DIR, { recursive: true });

  await ensureWpCli('global-setup:screenshots');

  const result = runSeed();
  writeFileSync(SEED_RESULT_FILE, JSON.stringify(result, null, 2));
  console.log(
    `[global-setup:screenshots] prêt — parent=${result.parent_email} noe_id=${result.noe_id} ` +
      `alma_id=${result.alma_id} next_week=${result.next_week} -> ${SEED_RESULT_FILE}`
  );
}
