/**
 * Motif HTML des téléphones (psc_tel_pattern(), CPT-07) tel que le
 * compilent les navigateurs : drapeau v (Chrome 112+, Firefox 116+,
 * Safari 17+) et drapeau u (navigateurs antérieurs), ancré comme
 * l'attribut pattern. Le motif et les cas viennent de
 * tel-pattern-cases.json, dont tests/unit/run.php vérifie qu'il reprend
 * psc_tel_pattern() et l'avis de psc_valid_phone().
 *
 * Usage : node tests/unit/tel-pattern-browser.cjs
 */
'use strict';

const cases = require('./tel-pattern-cases.json');

let failures = 0;
let checks = 0;
for (const flag of ['u', 'v']) {
  let re;
  try {
    re = new RegExp('^(?:' + cases.pattern + ')$', flag);
  } catch (e) {
    console.log(`  ÉCHEC — drapeau ${flag} : motif invalide (${e.message})`);
    failures++;
    continue;
  }
  for (const [kind, expected] of [['valid', true], ['invalid', false]]) {
    for (const number of cases[kind]) {
      checks++;
      if (re.test(number) !== expected) {
        failures++;
        console.log(`  ÉCHEC — drapeau ${flag} : « ${number} » attendu ${expected}`);
      }
    }
  }
}
console.log(`Motif téléphone (navigateur) : ${checks} vérification(s), ${failures} échec(s).`);
process.exit(failures ? 1 : 0);
