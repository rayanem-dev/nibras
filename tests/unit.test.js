// Contrôles sans serveur : traductions, versions, aide, tables sauvegardées, contrat vitrine. node --test tests/
const test = require('node:test'), assert = require('node:assert'), fs = require('fs'), path = require('path'), { execFileSync } = require('child_process');
const racine = require('path').join(__dirname, '..');
const lire = f => fs.readFileSync(path.join(__dirname, '..', f), 'utf8');
const T = require('../web/assets/i18n.js'), version = JSON.parse(lire('web/version.json')).version;

test('aucune traduction manquante, arabe en écriture arabe', () => {
  for (const [k, v] of Object.entries(T)) {
    assert.strictEqual(v.length, 3, k); v.forEach(x => assert.ok(x && x.trim(), k));
    assert.match(v[2], /[\u0600-\u06FF]/, k);
  }
});
test('toute clé utilisée existe', () => {
  const js = lire('web/assets/app.js') + lire('web/assets/ecole.js') + lire('web/assets/temps.js') + lire('web/assets/notes.js') + lire('web/assets/frais.js') + lire('web/assets/annonces.js');
  for (const m of js.matchAll(/(?:\bt|champ|bouton|valider|dire)\('([a-z0-9_]+)'/g)) if (!m[1].endsWith('_')) assert.ok(T[m[1]], m[1]);
});
test('chaque code de refus du serveur a un message', () => {
  const php = ['Comptes', 'Api', 'Ecole', 'Temps', 'Notes', 'Frais', 'Annonces', 'Suivi'].map(f => lire(`web/src/${f}.php`)).join('');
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
  for (const f of ['web/index.html', 'web/assets/app.js', 'web/assets/ecole.js', 'web/assets/temps.js', 'web/assets/notes.js', 'web/assets/frais.js', 'web/assets/annonces.js', 'web/manifest.json', 'web/.htaccess']) assert.doesNotMatch(lire(f), /github\.io|raw\.githubusercontent/, f);
  assert.doesNotMatch(lire('web/index.html'), /<script>|\son\w+=/);
  for (const f of ['app', 'ecole', 'temps', 'notes', 'frais', 'annonces']) assert.doesNotMatch(lire(`web/assets/${f}.js`), /\.innerHTML\s*=/);
});

test('moyennes : cas calculés à la main', () => {
  const php = `require 'web/src/bootstrap.php';
    $c = [1 => 4, 2 => 2, 3 => 1];
    $ev = [['id' => 1, 'matiere_id' => 1, 'poids' => 1], ['id' => 2, 'matiere_id' => 1, 'poids' => 2], ['id' => 3, 'matiere_id' => 2, 'poids' => 1], ['id' => 4, 'matiere_id' => 2, 'poids' => 1], ['id' => 5, 'matiere_id' => 3, 'poids' => 1]];
    $n = fn($v, $a = 'non') => ['note' => $v, 'absent' => $a];
    $notes = [1 => $n('12.00'), 2 => $n('15.00'), 3 => $n('9.50'), 4 => $n(null, 'non_justifie'), 5 => $n(null, 'justifie')];
    echo json_encode([Notes::calculer($c, $ev, $notes, 'exclue'), Notes::calculer($c, $ev, $notes, 'zero'), Notes::calculer($c, $ev, [1 => $n(null)], 'zero')]);`;
  const [exclue, zero, vide] = JSON.parse(execFileSync('php', ['-r', php], { cwd: racine }));
  // matière 1 : (12×1 + 15×2) / 3 = 14 ; matière 2 : 9,5 (ou (9,5 + 0) / 2) ; matière 3 : absence justifiée, pas de moyenne
  assert.strictEqual(exclue.matieres['1'], 14); assert.strictEqual(exclue.matieres['2'], 9.5); assert.strictEqual(exclue.matieres['3'], null);
  assert.strictEqual(exclue.generale, (14 * 4 + 9.5 * 2) / 6);
  assert.strictEqual(zero.matieres['2'], 4.75); assert.strictEqual(zero.generale, (14 * 4 + 4.75 * 2) / 6);
  assert.strictEqual(vide.generale, null, 'une note vide n’est pas un zéro');
});
