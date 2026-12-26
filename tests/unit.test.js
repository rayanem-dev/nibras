// Contrôles sans serveur : traductions, versions, aide, tables sauvegardées, contrat vitrine. node --test tests/
const test = require('node:test'), assert = require('node:assert'), fs = require('fs'), path = require('path');
const lire = f => fs.readFileSync(path.join(__dirname, '..', f), 'utf8');
const T = require('../web/assets/i18n.js'), version = JSON.parse(lire('web/version.json')).version;

test('aucune traduction manquante, arabe en écriture arabe', () => {
  for (const [k, v] of Object.entries(T)) {
    assert.strictEqual(v.length, 3, k); v.forEach(x => assert.ok(x && x.trim(), k));
    assert.match(v[2], /[\u0600-\u06FF]/, k);
  }
});
test('toute clé utilisée existe', () => {
  const js = lire('web/assets/app.js') + lire('web/assets/ecole.js') + lire('web/assets/temps.js');
  for (const m of js.matchAll(/(?:\bt|champ|bouton|valider|dire)\('([a-z0-9_]+)'/g)) if (!m[1].endsWith('_')) assert.ok(T[m[1]], m[1]);
});
test('chaque code de refus du serveur a un message', () => {
  const php = ['Comptes', 'Api', 'Ecole', 'Temps'].map(f => lire(`web/src/${f}.php`)).join('');
  const console_ = ['action', 'valeur', 'date', 'deja_payant', 'introuvable', 'methode', 'corps']; // console signée ou appel mal formé
  for (const m of php.matchAll(/Refus\('([a-z_]+)'/g)) if (!console_.includes(m[1])) assert.ok(T['err_' + m[1]], m[1]);
});
test('une seule version partout, nouveautés en trois langues', () => {
  assert.match(version, /^\d{4}\.\d{2}\.\d{2}\.\d+$/);
  assert.ok(lire('web/assets/app.js').includes(`VERSION = '${version}'`));
  const n = JSON.parse(lire('web/nouveautes.json')).versions[0];
  assert.strictEqual(n.version, version); for (const l of ['fr', 'en', 'ar']) assert.ok(n[l].length, l);
});
test('naim-kb.json à jour et conforme', () => {
  assert.strictEqual(lire('web/naim-kb.json'), require('../dev/generer.js')(), 'lancer : node dev/generer.js');
  const kb = JSON.parse(lire('web/naim-kb.json'));
  for (const p of kb.passages) {
    assert.match(p.id, /^[a-z0-9][a-z0-9._-]{1,79}$/); assert.ok(p.texte.length >= 40 && p.texte.length <= 1200, p.id + p.langue);
    assert.ok(['utilisateur', 'responsable'].includes(p.audience)); assert.doesNotMatch(p.texte, /https?:|<|github/);
  }
});
test('toute table de la base est sauvegardée ou écartée explicitement', () => {
  const a = lire('web/src/Adaptateur.php'), liste = n => [...a.match(new RegExp(`const ${n} = \\[(.*?)\\]`))[1].matchAll(/'(\w+)'/g)].map(m => m[1]);
  const connues = [...liste('TABLES'), ...liste('EXCLUES')];
  for (const f of fs.readdirSync(path.join(__dirname, '../web/src/sql'))) for (const m of lire('web/src/sql/' + f).matchAll(/CREATE TABLE (\w+)/g)) assert.ok(connues.includes(m[1]), m[1]);
});
test('aucune adresse interdite, briques présentes, scripts en ligne absents', () => {
  for (const f of ['web/index.html', 'web/assets/app.js', 'web/assets/ecole.js', 'web/assets/temps.js', 'web/manifest.json', 'web/.htaccess']) assert.doesNotMatch(lire(f), /github\.io|raw\.githubusercontent/, f);
  assert.doesNotMatch(lire('web/index.html'), /<script>|\son\w+=/);
  for (const f of ['app', 'ecole', 'temps']) assert.doesNotMatch(lire(`web/assets/${f}.js`), /\.innerHTML\s*=/);
});
