/**
 * Montants lisibles côté navigateur (RED-15) : assets/js/psc-montants.js
 * doit rendre exactement les chaînes de montants-cases.json, que
 * tests/unit/run.php vérifie aussi sur psc_format_euros() — même montant,
 * même texte, avant et après un clic dans le planning.
 *
 * Usage : node tests/unit/montants-browser.cjs
 */
'use strict';

const fs = require('fs');
const path = require('path');
const vm = require('vm');
const { cases } = require('./montants-cases.json');

const sandbox = { window: {} };
vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../../assets/js/psc-montants.js'), 'utf8'), sandbox);
const euros = sandbox.window.PscMontants && sandbox.window.PscMontants.euros;

let failures = 0;
let checks = 0;
if (typeof euros !== 'function') {
  console.log('  ÉCHEC — window.PscMontants.euros absent');
  process.exit(1);
}
for (const [input, expected] of cases) {
  checks++;
  const actual = euros(input);
  if (actual !== expected) {
    failures++;
    console.log(`  ÉCHEC — ${JSON.stringify(input)} : attendu ${JSON.stringify(expected)}, obtenu ${JSON.stringify(actual)}`);
  }
}
console.log(`Montants (navigateur) : ${checks} vérification(s), ${failures} échec(s).`);
process.exit(failures ? 1 : 0);
