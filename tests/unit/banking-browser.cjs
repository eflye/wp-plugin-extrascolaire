// Tests des vrais champs dans Chromium, sans serveur WordPress ni coordonnées réelles.
const { chromium } = require('@playwright/test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const root = path.resolve(__dirname, '../..');
const cases = require('./iban-cases.json');
const rules = {
    patterns: require('../../includes/data/iban-patterns.json'),
    uk: require('../../includes/data/uk-modulus.json'),
    sepa: require('../../includes/data/sepa-countries.json')
};
(async () => {
    const browser = await chromium.launch({ headless: true });
    try {
        const page = await browser.newPage();
        for (const file of ['guest-request.php', 'portal-profil.php', 'admin-parents.php', 'admin-settings.php']) {
            const template = fs.readFileSync(path.join(root, 'templates', file), 'utf8');
            const input = template.replace(/<\?php[\s\S]*?\?>/g, 'Erreur IBAN').match(/<input[^>]+name="(?:sepa|org)_iban"[^>]*>/)[0];
            assert.ok(input.includes('data-bank-validation="iban"'), file);
            await page.setContent('<form>' + input + '<button>Envoyer</button></form>');
            await page.evaluate(data => { window.PSC_BANK = data; }, rules);
            await page.addScriptTag({ path: path.join(root, 'assets/js/banking.js') });
            const failures = await page.evaluate(({ cases, sepa }) => {
                const input = document.querySelector('input');
                input.required = true;
                return cases.filter(c => {
                    // type=text retire lui-même CR/LF : tester aussi les caractères
                    // de contrôle au niveau PHP, où ils arrivent via POST direct.
                    if (/[\r\n]/.test(c.value)) return false;
                    input.value = c.value;
                    input.dispatchEvent(new Event('input'));
                    // Champs de prélèvement : un IBAN valide hors zone SEPA est refusé.
                    const expected = c.valid && sepa.includes(c.value.replace(/[ \u00a0\u202f]/g, '').slice(0, 2).toUpperCase());
                    return input.checkValidity() !== expected;
                }).map(c => c.label);
            }, { cases, sepa: rules.sepa });
            assert.deepEqual(failures, [], file);
            await page.evaluate(() => {
                window.submissions = 0;
                document.querySelector('form').addEventListener('submit', e => { e.preventDefault(); window.submissions++; });
            });
            const field = page.locator('input');
            await field.fill('FR7630006000011234567890188');
            await page.locator('button').click();
            assert.equal(await page.evaluate(() => window.submissions), 0, file + ' bloque le formulaire invalide');
            await field.fill('FR76 3000 6000 0112 3456 7890 189');
            await page.locator('button').click();
            assert.equal(await page.evaluate(() => window.submissions), 1, file + ' accepte la correction');
            // Clavier (RGAA 12.13) : Tab quitte un IBAN invalide, l'erreur
            // est posée sur le champ et reliée par aria-describedby.
            await field.fill('FR7630006000011234567890188');
            await field.focus();
            await page.keyboard.press('Tab');
            assert.equal(await page.evaluate(() => document.activeElement && document.activeElement.tagName), 'BUTTON', file + ' : Tab quitte le champ invalide');
            const report = await field.evaluate(el => {
                const ids = (el.getAttribute('aria-describedby') || '').split(/\s+/);
                const message = ids.map(id => document.getElementById(id)).find(node => node && node.classList.contains('psc-bank-error'));
                return { invalid: el.getAttribute('aria-invalid'), text: message ? message.textContent : null, live: message ? message.getAttribute('aria-live') : null };
            });
            assert.deepEqual(report, { invalid: 'true', text: 'Erreur IBAN', live: 'polite' }, file + ' : erreur annoncée et reliée');
            await page.keyboard.press('Shift+Tab');
            await page.keyboard.press('Tab');
            assert.equal(await page.evaluate(() => document.activeElement && document.activeElement.tagName), 'BUTTON', file + ' : second passage');
            await field.fill('FR76 3000 6000 0112 3456 7890 189');
            assert.deepEqual(await field.evaluate(el => [el.getAttribute('aria-invalid'), document.querySelector('.psc-bank-error').textContent]), [null, ''], file + ' : erreur retirée après correction');
            await field.fill('invalide');
            await field.evaluate(el => { el.disabled = true; });
            assert.equal(await field.evaluate(el => el.checkValidity()), true, 'prélèvement désactivé');
            await field.evaluate(el => { el.disabled = false; });
            assert.equal(await field.evaluate(el => el.checkValidity()), false, 'prélèvement réactivé');
            console.log(file + ' : ' + cases.filter(c => !/[\r\n]/.test(c.value)).length + ' cas IBAN, blocage, correction et désactivation vérifiés.');
        }
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exit(1); });
