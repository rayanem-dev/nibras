// Base de test vidée, installation par install.php, serveur PHP local. Utilisé par l'intégration et le parcours.
const { spawn, execFileSync } = require('child_process'), fs = require('fs'), os = require('os'), path = require('path'), crypto = require('crypto');
const racine = path.join(__dirname, '..');
const DSN = process.env.NIBRAS_TEST_DSN || 'mysql:host=127.0.0.1;dbname=nibras_test;charset=utf8mb4';
const USER = process.env.NIBRAS_TEST_USER || 'nib', PASS = process.env.NIBRAS_TEST_PASS || 'nib';
const CLE = crypto.randomBytes(32).toString('hex'), INSTALL = crypto.randomBytes(32).toString('hex');
const ADMIN = { identifiant: 'editeur', mdp: crypto.randomBytes(9).toString('hex') };

async function demarrer(port) {
  if (!/_test\b/.test(DSN)) throw new Error('La base de test doit finir par « _test » : elle est vidée.');
  const dossier = fs.mkdtempSync(path.join(os.tmpdir(), 'nibras-')), base = `http://127.0.0.1:${port}`;
  const conf = path.join(dossier, 'config.php');
  const q = s => "'" + String(s).replace(/['\\]/g, '\\$&') + "'";
  fs.writeFileSync(conf, `<?php return ['db_dsn'=>${q(DSN)},'db_user'=>${q(USER)},'db_pass'=>${q(PASS)},'app_url'=>${q(base)},'install_key'=>${q(INSTALL)},'jawla_admin_key'=>${q(CLE)},'jawla_admin_http'=>true,'mail_off'=>true,'data_dir'=>${q(path.join(dossier, 'data'))}];`);
  execFileSync('php', ['-r', `$p=new PDO(${q(DSN)},${q(USER)},${q(PASS)});$p->exec('SET FOREIGN_KEY_CHECKS=0');foreach($p->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $t)$p->exec("DROP TABLE \`$t\`");`]);
  const srv = spawn('php', ['-d', 'session.save_path=' + dossier, '-S', `127.0.0.1:${port}`, '-t', path.join(racine, 'web'), path.join(__dirname, 'routeur.php')], { env: { ...process.env, NIBRAS_CONFIG: conf, PHP_CLI_SERVER_WORKERS: '4' }, stdio: 'ignore', detached: true });
  for (let i = 0; ; i++) { try { await fetch(base + '/version.json'); break; } catch (e) { if (i > 50) throw e; await new Promise(r => setTimeout(r, 100)); } }
  const r = await fetch(base + '/install.php', { method: 'POST', body: new URLSearchParams({ cle: INSTALL, identifiant: ADMIN.identifiant, mot_de_passe: ADMIN.mdp }) });
  const page = await r.text(); if (!page.includes('Compte éditeur créé')) throw new Error('installation : ' + page);
  return { base, dossier, arreter: () => { try { process.kill(-srv.pid); } catch (e) {} fs.rmSync(dossier, { recursive: true, force: true }); } };
}

function client(base) {
  let cookie = '', csrf = '';
  const api = async (action, d = {}, entete) => {
    const r = await fetch(base + '/api.php', { method: 'POST', headers: { 'Content-Type': 'application/json', 'X-CSRF': entete ?? csrf, Cookie: cookie }, body: JSON.stringify({ action, ...d }) });
    const c = r.headers.get('set-cookie'); if (c) cookie = c.split(';')[0];
    const j = await r.json(); if (j.csrf) csrf = j.csrf; return { code: r.status, ...j };
  };
  return { api, connecter: async (code, identifiant, mot_de_passe) => { await api('moi'); return api('connexion', { code, identifiant, mot_de_passe }); } };
}

function signer(base, methode, chemin, corps = '', o = {}) {
  const t = String(o.temps ?? Math.floor(Date.now() / 1000)), n = o.nonce ?? crypto.randomBytes(16).toString('hex');
  const sig = crypto.createHmac('sha256', o.cle ?? CLE).update([methode, chemin, t, n, crypto.createHash('sha256').update(corps).digest('hex')].join('\n')).digest('hex');
  const h = { 'X-JD-Time': t, 'X-JD-Nonce': n, 'X-JD-Sig': sig }; if (methode === 'POST') h['X-JD-Idem'] = o.idem ?? crypto.randomBytes(16).toString('hex');
  return fetch(base + chemin, { method: methode, headers: h, body: methode === 'POST' ? corps : undefined }).then(async r => { const x = await r.text(); return { code: r.status, ...(x ? JSON.parse(x) : {}) }; });
}
module.exports = { demarrer, client, signer, ADMIN };
