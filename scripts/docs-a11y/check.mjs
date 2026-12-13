import { spawn } from 'node:child_process';
import { readdirSync } from 'node:fs';
import { sep } from 'node:path';
import process from 'node:process';
import { setTimeout as delay } from 'node:timers/promises';
import { chromium } from '@playwright/test';
import AxeBuilder from '@axe-core/playwright';

const baseUrl = 'http://127.0.0.1:8000';
// Toutes les pages du site construit (site/<page>/index.html), plutôt
// qu'une liste tenue à la main : une page ajoutée est contrôlée d'office.
const siteDir = 'site';
const pages = readdirSync(siteDir, { recursive: true })
  .map((file) => String(file).split(sep).join('/'))
  .filter((file) => file === 'index.html' || file.endsWith('/index.html'))
  .map((file) => file.slice(0, -'index.html'.length).replace(/\/$/, ''))
  .filter((page) => !page.startsWith('assets/') && !page.startsWith('search/'))
  .sort();
if (pages.length === 0) {
  throw new Error(`Aucune page dans ${siteDir}/ : lancer mkdocs build avant ce contrôle.`);
}

async function waitForServer() {
  for (let attempt = 0; attempt < 40; attempt += 1) {
    try {
      const response = await fetch(`${baseUrl}/`);
      if (response.ok) return;
    } catch {}
    await delay(100);
  }
  throw new Error('Le serveur HTTP de prévisualisation ne répond pas.');
}

const server = spawn('python3', ['-m', 'http.server', '8000', '--directory', siteDir], {
  stdio: ['ignore', 'ignore', 'inherit'],
});

let browser;
let exitCode = 0;
try {
  await waitForServer();
  browser = await chromium.launch({ headless: true });
  const context = await browser.newContext();
  const page = await context.newPage();

  for (const path of pages) {
    const url = `${baseUrl}/${path ? `${path}/` : ''}`;
    await page.goto(url, { waitUntil: 'networkidle' });
    const results = await new AxeBuilder({ page }).include('.md-content').analyze();
    if (results.violations.length === 0) {
      console.log(`OK ${path || '/'}`);
      continue;
    }

    console.log(`\n${path || '/'} — ${results.violations.length} violation(s)`);
    for (const violation of results.violations) {
      console.log(`- [${violation.impact || 'unknown'}] ${violation.id}: ${violation.help}`);
      for (const node of violation.nodes) console.log(`  ${node.html}`);
      if (violation.impact === 'serious' || violation.impact === 'critical') exitCode = 1;
    }
  }
} finally {
  if (browser) await browser.close();
  server.kill('SIGTERM');
}

process.exitCode = exitCode;
