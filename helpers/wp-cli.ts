/**
 * WP-CLI dans le conteneur WordPress — source unique pour les scénarios
 * Playwright et les globalSetup.
 *
 * Toutes les commandes passent par `exec -u www-data`, comme en CI
 * (.github/workflows/e2e.yml) et dans bin/test-stack.sh : un fichier ou un
 * dossier créé en root sous wp-content/uploads (dossier privé des documents,
 * factures, justificatifs) reste ensuite inaccessible en écriture au serveur
 * web et aux scripts bin/verify-*.php, qui échouent alors loin de la cause.
 */

import { execFileSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { existsSync, mkdirSync, readFileSync, renameSync, writeFileSync } from 'node:fs';
import * as https from 'node:https';
import * as path from 'node:path';
import { ENGINE, CONTAINER } from './env';

export const CONTAINER_WP_CLI = '/usr/local/bin/wp-cli.phar';
export const CONTAINER_WP_PATH = '/var/www/html';
export const CONTAINER_PLUGIN_PATH = `${CONTAINER_WP_PATH}/wp-content/plugins/periscolaire-registration`;

/** Utilisateur du serveur web dans l'image officielle WordPress. */
export const WEB_USER = 'www-data';

const WP_CLI_URL = 'https://github.com/wp-cli/wp-cli/releases/download/v2.12.0/wp-cli-2.12.0.phar';
const HOST_WP_CLI = path.resolve(__dirname, '..', '.cache', 'wp-cli.phar');

/**
 * Lance WP-CLI et renvoie sa sortie standard brute. Les paramètres globaux
 * (`--path`, `--require`) peuvent figurer n'importe où dans `args`.
 */
export function wp(...args: string[]): string {
  return execFileSync(
    ENGINE,
    [
      'exec', '-u', WEB_USER,
      // Le dossier personnel de www-data ne lui appartient pas : cache ailleurs.
      '-e', 'WP_CLI_CACHE_DIR=/tmp/wp-cli-cache',
      CONTAINER, 'php', CONTAINER_WP_CLI, `--path=${CONTAINER_WP_PATH}`, ...args,
    ],
    { encoding: 'utf8' }
  );
}

/**
 * Dernière ligne de la forme `{…}` d'une sortie WP-CLI, décodée : les seeds
 * bin/seed-*.php terminent par une ligne JSON, qu'un avertissement PHP ou
 * WP-CLI peut précéder.
 */
export function parseJsonLine<T>(output: string, label: string): T {
  const line = output
    .split('\n')
    .map((l) => l.trim())
    .filter(Boolean)
    .reverse()
    .find((l) => l.startsWith('{') && l.endsWith('}'));
  if (!line) {
    throw new Error(`${label} : aucune ligne JSON dans la sortie WP-CLI.\n--- sortie ---\n${output}`);
  }
  return JSON.parse(line) as T;
}

/** Commande d'un script bin/seed-*.php (`bin/<name>.php`, commande `<name>`), résultat JSON décodé. */
export function runSeed<T>(name: string, ...args: string[]): T {
  return parseJsonLine<T>(wp(`--require=${CONTAINER_PLUGIN_PATH}/bin/${name}.php`, name, ...args), name);
}

function download(url: string): Promise<Buffer> {
  return new Promise((resolve, reject) => {
    https
      .get(url, (res) => {
        const status = res.statusCode ?? 0;
        if (status >= 300 && status < 400 && res.headers.location) {
          res.resume();
          download(res.headers.location).then(resolve, reject);
          return;
        }
        if (status !== 200) {
          res.resume();
          reject(new Error(`Téléchargement de ${url} échoué : HTTP ${status}`));
          return;
        }
        const chunks: Buffer[] = [];
        res.on('data', (c: Buffer) => chunks.push(c));
        res.on('end', () => resolve(Buffer.concat(chunks)));
        res.on('error', reject);
      })
      .on('error', reject);
  });
}

/**
 * Télécharge wp-cli.phar dans .cache/ et n'y place le fichier qu'après
 * contrôle de l'empreinte SHA-512 publiée (comme bin/test-stack.sh et la CI).
 */
async function downloadWpCli(): Promise<void> {
  const [phar, sum] = await Promise.all([download(WP_CLI_URL), download(`${WP_CLI_URL}.sha512`)]);
  const expected = sum.toString('utf8').trim().split(/\s+/)[0].toLowerCase();
  const actual = createHash('sha512').update(phar).digest('hex');
  if (!/^[0-9a-f]{128}$/.test(expected) || actual !== expected) {
    throw new Error('wp-cli.phar : empreinte SHA-512 différente de celle publiée, fichier rejeté.');
  }
  mkdirSync(path.dirname(HOST_WP_CLI), { recursive: true });
  const tmp = `${HOST_WP_CLI}.part`;
  writeFileSync(tmp, phar);
  renameSync(tmp, HOST_WP_CLI);
  writeFileSync(`${HOST_WP_CLI}.sha512`, `${expected}\n`);
}

function containerHasWpCli(): boolean {
  try {
    execFileSync(ENGINE, ['exec', CONTAINER, 'test', '-f', CONTAINER_WP_CLI], { stdio: 'ignore' });
    return true;
  } catch {
    return false;
  }
}

/**
 * Fournit WP-CLI au conteneur s'il ne l'a pas (l'image wordpress:latest ne
 * l'embarque pas), depuis le cache local du poste.
 */
export async function ensureWpCli(label = 'global-setup'): Promise<void> {
  if (containerHasWpCli()) return;
  if (!existsSync(HOST_WP_CLI)) {
    console.log(`[${label}] wp-cli.phar absent du conteneur : téléchargement (empreinte vérifiée)...`);
    await downloadWpCli();
  } else if (existsSync(`${HOST_WP_CLI}.sha512`)) {
    const expected = readFileSync(`${HOST_WP_CLI}.sha512`, 'utf8').trim().split(/\s+/)[0].toLowerCase();
    const actual = createHash('sha512').update(readFileSync(HOST_WP_CLI)).digest('hex');
    if (actual !== expected) {
      throw new Error(`${HOST_WP_CLI} ne correspond plus à son empreinte : supprimez-le pour le retélécharger.`);
    }
  }
  const run = (args: string[]) => execFileSync(ENGINE, args, { stdio: ['ignore', 'pipe', 'inherit'] });
  run(['cp', HOST_WP_CLI, `${CONTAINER}:${CONTAINER_WP_CLI}`]);
  run(['exec', CONTAINER, 'chmod', '+x', CONTAINER_WP_CLI]);
}
