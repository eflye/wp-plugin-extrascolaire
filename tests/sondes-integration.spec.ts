/**
 * Sondes PHP de tests/integration/ jouées par WP-CLI (wp eval-file), sous
 * www-data. Une sonde signale un invariant cassé par une exception ou un
 * code de sortie non nul : l'appel échoue alors et le test avec lui.
 *
 * Elles passent ici plutôt que dans l'étape « Vérifications PHP autonomes »
 * d'e2e.yml : plusieurs supposent l'année scolaire active posée par le
 * peuplement (global-setup), et ce fichier se joue aussi sur la stack de
 * test locale (npm run test:local). Chacune nettoie ce qu'elle crée
 * (transaction annulée ou suppression par identifiant).
 */
import { test } from '@playwright/test';
import { wp, CONTAINER_PLUGIN_PATH } from '../helpers/wp-cli';

const SONDES = [
  'conversations-ownership',
  'impersonation-admin-screens',
  'impersonation-readonly-display',
  'impersonation-registry',
  'impersonation-retention',
  'installer-move-tree',
  'intervenants-capacites',
  'menu-origin',
  'privacy-rights',
  'private-storage-receipt',
  'sidscm-registry',
];

for (const sonde of SONDES) {
  test(`sonde ${sonde}`, () => {
    wp('eval-file', `${CONTAINER_PLUGIN_PATH}/tests/integration/${sonde}.php`);
  });
}
