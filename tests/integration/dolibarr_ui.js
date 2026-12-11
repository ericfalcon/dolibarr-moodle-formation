// Parcours de l'interface du module dans un vrai navigateur.
// Usage : node dolibarr_ui.js <url_dolibarr>
const { start, scan, messages, check, finish } = require('./lib');
const base = process.argv[2];
const problems = [];

(async () => {
  const { browser, p } = await start(base, problems);
  const M = base + '/custom/gestionformation/';
  try {
    // 1. Toutes les pages du module s'affichent sans erreur. Les URL d'action
    // qui demandent un jeton CSRF sont testées plus bas en cliquant les liens.
    const pages = ['list.php', 'card.php?id=1', 'card.php?action=create', 'card.php?id=1&action=edit', 'session.php?id=1',
      'session.php?id=1&action=edit&sid=2', 'session_card.php?id=1', 'session_card.php?id=2', 'session_card.php?id=3',
      'seance.php?id=1', 'emargement.php?id=1', 'emargement.php?id=2', 'progression.php?id=1', 'bpf.php?year=2026',
      'lheo.php', 'lheo.php?formation=1', 'moodle_import.php', 'company_link.php', 'company_report.php',
      'sync_pending.php', 'admin/setup.php'];
    for (const u of pages) {
      const r = await p.goto(M + u);
      check(problems, r && r.status() === 200, 'page ' + u + ' (' + (r ? r.status() : 'aucune réponse') + ')');
      await scan(p, u, problems);
    }

    // 2. BPF d'une inscription : icône d'édition, saisie, enregistrement.
    await p.goto(M + 'session_card.php?id=3');
    await Promise.all([p.waitForNavigation(), p.click('a[href*="action=editbpf"]')]);
    check(problems, !!(await p.$('input[value="savebpf"]')), 'formulaire BPF de l\'inscription');
    await p.fill('input[name="heures_realisees"]', '7');
    await Promise.all([p.waitForNavigation(), p.click('form:has(input[value="savebpf"]) [type=submit]')]);
    check(problems, /BPF/.test(await messages(p)), 'enregistrement BPF de l\'inscription');
    await scan(p, 'savebpf', problems);

    // 3. Bilan BPF : lien d'édition puis export CSV.
    await p.goto(M + 'bpf.php?year=2026');
    const href = await p.getAttribute('table a[href*="action=editbpf"]', 'href');
    await p.goto(new URL(href, p.url()).href);
    check(problems, !!(await p.$('input[value="savebpf"]')), 'bilan BPF → édition d\'une inscription');
    await p.goto(M + 'bpf.php?year=2026');
    const [dl] = await Promise.all([p.waitForEvent('download'), p.click('a[href*="action=csv"]')]);
    check(problems, dl.suggestedFilename() === 'bpf_2026.csv', 'export CSV du BPF (' + dl.suggestedFilename() + ')');

    // 4. Inscription manuelle puis suppression.
    await p.goto(M + 'session_card.php?id=1');
    await p.fill('input[name="email"]', 'ui.test@example.com');
    await p.fill('input[name="firstname"]', 'Test');
    await p.fill('input[name="lastname"]', 'Interface');
    await Promise.all([p.waitForNavigation(), p.click('form:has(input[value="addinscription"]) [type=submit]')]);
    await scan(p, 'addinscription', problems);
    const row = p.locator('tr', { hasText: 'Interface' }).filter({ has: p.locator('a[href*="action=deleteinscription"]') });
    check(problems, await row.count() === 1, 'inscription ajoutée à la session');
    await Promise.all([p.waitForNavigation(), row.locator('a[href*="action=deleteinscription"]').click()]);
    await scan(p, 'deleteinscription', problems);
    check(problems, await p.locator('tr', { hasText: 'Interface' }).count() === 0, 'inscription supprimée');

    // 5. Reconduction de la session.
    await p.goto(M + 'session_card.php?id=1');
    await p.click('text=/rollover/i');
    await p.fill('input[name="new_ref"]', 'S-ROLL');
    await Promise.all([p.waitForNavigation(), p.click('form:has(input[value="dorollover"]) [type=submit]')]);
    await scan(p, 'rollover', problems);
    check(problems, (await p.content()).includes('S-ROLL'), 'reconduction de la session');

    // 6. Configuration du module : enregistrement.
    await p.goto(M + 'admin/setup.php');
    await Promise.all([p.waitForNavigation(), p.locator('form[method="POST"] [type=submit]').first().click()]);
    await scan(p, 'setup', problems);

    // 7. Attestations et feuille d'émargement en PDF, par les liens de la fiche.
    for (const u of ['attestation.php?type=entree&iid=5', 'attestation.php?type=fin&iid=5&resultat=atteint', 'emargement_pdf.php?session=1']) {
      const r = await p.request.get(M + u);
      check(problems, r.status() === 200 && (r.headers()['content-type'] || '').includes('pdf'), 'PDF ' + u);
    }

    // 8. Éditeur LHEO : l'enregistrement automatique dans Dolibarr aboutit.
    await p.goto(M + 'lheo.php');
    const editor = async () => {
      for (let i = 0; i < 60; i++) {
        const f = p.frames().find(x => x.url().includes('editeur-lheo'));
        if (f && await f.evaluate(() => !!(window._lheo && window._lheo.cat)).catch(() => false)) return f;
        await p.waitForTimeout(250);
      }
      return null;
    };
    let frame = await editor();
    check(problems, !!frame, 'éditeur LHEO chargé');
    if (frame) {
      await frame.evaluate(() => { const L = window._lheo; const c = L.cat; c.push({ id: 'ci1', intitule: 'Essai CI', actions: [] }); L.cat = c; L.persist(); });
      await p.waitForFunction(() => /Enregistré|Saved/.test(document.getElementById('gf-lheo-status').textContent), null, { timeout: 15000 }).catch(() => {});
      const st = await p.textContent('#gf-lheo-status');
      check(problems, /Enregistré|Saved/.test(st), 'sauvegarde LHEO dans Dolibarr (« ' + st.trim() + ' »)');
      // Rechargement : le catalogue revient de Dolibarr.
      await p.evaluate(() => localStorage.clear());
      await p.reload();
      frame = await editor();
      const found = frame && await frame.evaluate(() => window._lheo.cat.some(x => x.id === 'ci1'));
      check(problems, !!found, 'catalogue LHEO relu depuis Dolibarr');
      await scan(p, 'lheo reload', problems);
    }
  } catch (e) {
    problems.push('Exception : ' + e.message.split('\n')[0]);
  }
  await finish(browser, problems);
})();
