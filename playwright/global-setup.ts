/**
 * globalSetup Playwright — prépare l'état de départ du parcours
 * journeys/parent-connu.md en exécutant bin/seed-journey.php via WP-CLI
 * dans le conteneur WordPress, pour le(s) profil(s) réellement demandés
 * (--project=test|demo).
 *
 * C'est le contrat seed->test : ce fichier ne réimplémente JAMAIS la
 * logique de seed en JS, il se contente d'appeler le script PHP et de
 * parser sa sortie.
 *
 * L'environnement Playwright (host) ne peut pas parler directement à la
 * base WordPress : les fichiers core sont dans un volume Docker/Podman
 * nommé, invisible du host (seul le plugin est bind-mounté). On passe
 * donc par `podman exec` (ou `docker exec`, configurable) pour lancer
 * WP-CLI dans le conteneur — cf. helpers/env.ts pour les variables qui
 * désignent la cible (stack de travail par défaut, stack de test avec
 * bin/test-stack.sh). WP-CLI lui-même n'est pas préinstallé dans
 * l'image `wordpress:latest` : on le fournit au conteneur au besoin,
 * une fois, depuis un cache local sur le host (le conteneur n'a pas
 * d'accès réseau sortant dans cet environnement).
 */

import type { FullConfig } from '@playwright/test';
import { mkdirSync, writeFileSync } from 'node:fs';
import * as path from 'node:path';
import { CONTAINER, WORK_CONTAINER } from '../helpers/env';
import { ensureWpCli, runSeed as runSeedCommand } from '../helpers/wp-cli';

const ROOT = path.resolve(__dirname, '..');
const OUT_DIR = path.join(ROOT, '.playwright');

export interface SeedResult {
  profile: 'test' | 'demo';
  parent_email: string;
  parent_id: number;
  /** Clé de l'année scolaire du planning (v5 : plus de trimestre). */
  year_key: string;
  enfants: Array<{ index: number; prenom: string; nom: string; classe: string }>;
  open_day: string | null;
  locked_day: string | null;
  months: string[];
  /** URL de la page portant le formulaire, résolue par l'extension elle-même. */
  form_page_url: string;
}

/**
 * Peuplement sous www-data (helpers/wp-cli.ts) : exécuté en root, il
 * créerait un dossier privé appartenant à root, et les dépôts ultérieurs des
 * familles échoueraient en silence — le fichier n'est pas écrit et la
 * colonne reste vide.
 */
function runSeed(profile: 'test' | 'demo'): SeedResult {
  return runSeedCommand<SeedResult>('seed-journey', `--profile=${profile}`);
}

/**
 * `FullConfig.projects` liste TOUJOURS tous les projets déclarés dans
 * playwright.config.ts, y compris quand la commande est lancée avec
 * --project=xxx (vérifié en conditions réelles : `--project=test` seul
 * seedait quand même 'test' ET 'demo'). Comme chaque profil désactive tous
 * les autres trimestres pour rester sans ambiguïté (bin/seed-journey.php),
 * seeder les deux à chaque run écrase l'état actif du profil qu'on ne
 * teste pas. On lit donc --project directement dans argv plutôt que dans
 * FullConfig, pour ne seeder QUE le(s) profil(s) réellement sélectionnés.
 */
function selectedProfiles(): Array<'test' | 'demo'> {
  const profiles = new Set<'test' | 'demo'>();
  const argv = process.argv;
  for (let i = 0; i < argv.length; i++) {
    const arg = argv[i];
    let value: string | null = null;
    if (arg === '--project' && argv[i + 1]) {
      value = argv[i + 1];
    } else if (arg.startsWith('--project=')) {
      value = arg.slice('--project='.length);
    }
    if (value === 'test' || value === 'demo') {
      profiles.add(value);
    }
  }
  // Aucun --project (ex. `playwright test` nu, qui exécuterait tous les
  // projets) : on retombe sur le profil par défaut documenté, "test", plutôt
  // que de seeder (et donc activer) 'demo' silencieusement à sa place.
  return profiles.size > 0 ? [...profiles] : ['test'];
}

export default async function globalSetup(_config: FullConfig): Promise<void> {
  mkdirSync(OUT_DIR, { recursive: true });

  const profiles = selectedProfiles();

  // Le peuplement remplace les familles, l'année active et l'horloge du
  // site visé. Sur la stack de travail, ce sont les données de
  // développement qui disparaissent : on le dit avant de le faire, sans
  // l'interdire (un seed volontaire de la base de travail reste possible).
  if (CONTAINER === WORK_CONTAINER && !process.env.CI) {
    console.warn(
      `[global-setup] ATTENTION : le peuplement va écraser la base de la stack de travail (${CONTAINER}).\n` +
        '[global-setup] Pour tester sans y toucher : npm run test:local (stack de test, cf. bin/test-stack.sh).'
    );
  }

  await ensureWpCli();

  for (const profile of profiles) {
    const result = runSeed(profile);
    const outFile = path.join(OUT_DIR, `seed.${profile}.json`);
    writeFileSync(outFile, JSON.stringify(result, null, 2));
    console.log(
      `[global-setup] profil '${profile}' prêt — open_day=${result.open_day} ` +
        `locked_day=${result.locked_day} parent=${result.parent_email} ` +
        `mois=${result.months.join(',')} -> ${outFile}`
    );
  }
}
