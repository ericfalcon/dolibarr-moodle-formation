// Outils communs aux scénarios navigateur : connexion, détection des erreurs
// PHP/SQL/JS et des réponses HTTP en erreur, vérifications qui font échouer
// le job.
const { chromium } = require('playwright');

const PHP_ERR = /(Fatal error|Warning|Notice|Deprecated|Uncaught|Parse error)(<\/b>)?: [^<]{0,200}/g;
const SQL_ERR = /DB_ERROR|Error SQL|SQL error/i;

async function start(base, problems) {
  const browser = await chromium.launch();
  const ctx = await browser.newContext({ acceptDownloads: true, viewport: { width: 1300, height: 900 } });
  const p = await ctx.newPage();
  p.on('pageerror', e => problems.push('JS ' + p.url() + ' : ' + e.message));
  p.on('response', r => { if (r.status() >= 400 && r.url().includes('/custom/')) problems.push('HTTP ' + r.status() + ' ' + r.url()); });
  p.on('dialog', d => d.accept());
  await p.goto(base + '/index.php');
  await p.fill('#username', 'admin');
  await p.fill('#password', 'Admin1234!');
  await Promise.all([p.waitForNavigation(), p.click('input[type=submit]')]);
  if (!(await p.$('#mainmenua_home, .login_block, #topmenu-login-dropdown'))) throw new Error('Connexion Dolibarr impossible');
  return { browser, p };
}

// Relève les erreurs PHP ou SQL affichées dans la page courante.
async function scan(p, label, problems) {
  const html = await p.content();
  const m = html.match(PHP_ERR);
  if (m) problems.push(label + ' : PHP ' + m.slice(0, 2).join(' | '));
  if (SQL_ERR.test(html)) problems.push(label + ' : erreur SQL');
}

const messages = async (p) => (await p.$$eval('.jnotify-message', els => els.map(e => e.innerText.trim().replace(/\s+/g, ' ')))).join(' / ');

function check(problems, ok, label) {
  console.log((ok ? 'ok   ' : 'ÉCHEC') + ' ' + label);
  if (!ok) problems.push('Échec : ' + label);
}

async function finish(browser, problems) {
  await browser.close();
  if (problems.length) {
    console.log('\nProblèmes relevés :\n - ' + problems.join('\n - '));
    process.exit(1);
  }
  console.log('\nAucun problème relevé.');
}

module.exports = { start, scan, messages, check, finish };
