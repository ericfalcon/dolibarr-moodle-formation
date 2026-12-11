// Scénario de bout en bout Dolibarr ↔ Moodle réel, piloté depuis l'interface
// Dolibarr ; l'état côté Moodle est lu directement dans sa base.
// Usage : node e2e.js <url_dolibarr> <url_moodle> <jeton> <base_moodle> <id_cours_moodle>
// Variables : PGHOST, PGPORT, PGUSER, PGPASSWORD (lecture de la base Moodle).
const { execFileSync } = require('child_process');
const { start, scan, messages, check, finish } = require('./lib');
const [base, murl, token, mdb, course] = process.argv.slice(2);
const problems = [];
const email = `e2e.${Date.now()}@example.com`;

const q = (sql) => execFileSync('psql', ['-d', mdb, '-Atc', sql]).toString().trim();
// Résumé de l'état Moodle du stagiaire : compte, inscription au cours, groupes.
const state = () => {
  const u = q(`SELECT id || '|' || suspended FROM mdl_user WHERE email = '${email}'`);
  if (!u) return { account: 'absent', enrolment: 'absent', groups: '' };
  const [id, susp] = u.split('|');
  const ue = q(`SELECT ue.status FROM mdl_user_enrolments ue JOIN mdl_enrol e ON e.id = ue.enrolid WHERE e.courseid = ${course} AND ue.userid = ${id}`);
  const groups = q(`SELECT string_agg(g.name, ',' ORDER BY g.name) FROM mdl_groups_members m JOIN mdl_groups g ON g.id = m.groupid WHERE m.userid = ${id} AND g.courseid = ${course}`);
  return { account: susp === '1' ? 'suspendu' : 'actif', enrolment: ue === '0' ? 'active' : ue === '1' ? 'suspendue' : 'absente', groups };
};
const expect = (label, want) => {
  const s = state();
  const ok = Object.keys(want).every(k => s[k] === want[k]);
  check(problems, ok, `${label} → Moodle : compte ${s.account}, inscription ${s.enrolment}, groupes [${s.groups}]`);
};

(async () => {
  const { browser, p } = await start(base, problems);
  const M = base + '/custom/gestionformation/';
  const add = async (sid) => {
    await p.goto(M + 'session_card.php?id=' + sid);
    await p.fill('input[name="email"]', email);
    await p.fill('input[name="firstname"]', 'Élise');
    await p.fill('input[name="lastname"]', 'Bout');
    await Promise.all([p.waitForNavigation(), p.click('form:has(input[value="addinscription"]) [type=submit]')]);
    await scan(p, 'inscription session ' + sid, problems);
    return messages(p);
  };
  const del = async (sid) => {
    await p.goto(M + 'session_card.php?id=' + sid);
    const row = p.locator('tr', { hasText: email }).filter({ has: p.locator('a[href*="action=deleteinscription"]') });
    await Promise.all([p.waitForNavigation(), row.locator('a[href*="action=deleteinscription"]').click()]);
    await scan(p, 'suppression session ' + sid, problems);
    return messages(p);
  };
  try {
    // Configuration de la connexion comme le ferait l'administrateur.
    await p.goto(M + 'admin/setup.php');
    await p.fill('input[name="MOODLESYNC_URL"]', murl);
    await p.fill('input[name="MOODLESYNC_TOKEN"]', token);
    await Promise.all([p.waitForNavigation(), p.click('form:has(input[name="MOODLESYNC_URL"]) [type=submit]')]);
    await scan(p, 'configuration', problems);
    await Promise.all([p.waitForNavigation(), p.click('form:has(input[value="testconnection"]) [type=submit]')]);
    await scan(p, 'test de connexion', problems);
    const cell = p.locator('tr:has(td:text-is("Moodle")) td').nth(1);
    const release = (await cell.count()) ? (await cell.innerText()).trim() : '';
    check(problems, /^\d+\.\d+/.test(release), 'test de connexion à Moodle (« ' + release + ' »)');

    await p.goto(M + 'moodle_import.php');
    await scan(p, 'catalogue Moodle', problems);
    check(problems, (await p.innerText('body')).includes('Excel avancé (e-learning)'), 'catalogue des cours Moodle');

    await add(1);
    expect('1. inscription session S-RECUE', { account: 'actif', enrolment: 'active', groups: 'S-RECUE' });
    await add(2);
    expect('2. inscription session S-DONNEE', { account: 'actif', enrolment: 'active', groups: 'S-DONNEE,S-RECUE' });

    await p.goto(M + 'progression.php?id=1');
    const refresh = p.locator('text=Rafraîchir depuis Moodle').first();
    if (await refresh.count()) await Promise.all([p.waitForNavigation(), refresh.click()]);
    await scan(p, 'progression', problems);
    check(problems, await p.locator('tr', { hasText: 'Bout' }).count() > 0, '3. progression Moodle affichée');

    await del(1);
    expect('4. suppression S-RECUE (autre session en cours)', { account: 'actif', enrolment: 'active', groups: 'S-DONNEE' });
    await del(2);
    expect('5. suppression S-DONNEE (plus aucune session)', { account: 'suspendu', enrolment: 'suspendue', groups: '' });
    const msg = await add(1);
    check(problems, /réactivé|reactivated/i.test(msg), '6. message de réactivation (« ' + msg + ' »)');
    expect('6. réinscription S-RECUE', { account: 'actif', enrolment: 'active', groups: 'S-RECUE' });
    await del(1);
    expect('7. suppression finale', { account: 'suspendu', enrolment: 'suspendue', groups: '' });
  } catch (e) {
    problems.push('Exception : ' + e.message.split('\n')[0]);
  }
  await finish(browser, problems);
})();
