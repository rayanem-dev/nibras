// Appli Android (TWA) : configuration cohérente avec le site, aucune clé dans le dépôt, assetlinks généré seulement à partir d'empreintes valides.
const test = require('node:test'); const assert = require('node:assert'); const fs = require('node:fs'); const path = require('node:path'); const os = require('node:os');
const R = path.join(__dirname, '..'); const lire = (f) => fs.readFileSync(path.join(R, f), 'utf8');
const { generer, ecrire } = require('../dev/gen-assetlinks');
test('twa-manifest.json : paquet, adresse, version alignées sur le site', () => {
  const t = JSON.parse(lire('android/twa-manifest.json')); const v = JSON.parse(lire('web/version.json')).version; const man = JSON.parse(lire('web/manifest.json'));
  assert.strictEqual(t.packageId, 'com.jawladev.pompa'); assert.strictEqual(t.host, 'pompa.jawladev.com'); assert.strictEqual(t.appVersion, v);
  const [a, b, c] = v.split('.').map(Number); assert.strictEqual(t.appVersionCode, a * 10000 + b * 100 + c);
  assert.strictEqual(t.themeColor.toLowerCase(), man.theme_color.toLowerCase()); assert.strictEqual(t.enableNotifications, false);
  assert.ok(!/github\.io|raw\.githubusercontent/.test(JSON.stringify(t)));
});
test('aucune clé de signature ni mot de passe dans le dépôt', () => {
  const dossier = fs.readdirSync(path.join(R, 'android')); assert.ok(!dossier.some((f) => /\.(keystore|jks|p12|pfx)$/i.test(f)));
  assert.ok(/\*\.keystore/.test(lire('.gitignore')));
});
test('assetlinks : rien sans empreinte, refus d\'une empreinte invalide, JSON conforme sinon', () => {
  assert.strictEqual(generer('# vide\n'), null); assert.throws(() => generer('AB:CD'));
  const e = Array.from({ length: 32 }, (_, i) => (i * 7 % 256).toString(16).padStart(2, '0').toUpperCase()).join(':');
  const r = generer('# x\n' + e.toLowerCase() + '\n'); assert.strictEqual(r[0].target.package_name, 'com.jawladev.pompa'); assert.deepStrictEqual(r[0].target.sha256_cert_fingerprints, [e]);
  const d = fs.mkdtempSync(path.join(os.tmpdir(), 'al-')); const racine = fs.mkdtempSync(path.join(os.tmpdir(), 'ra-')); fs.mkdirSync(path.join(racine, 'android')); fs.writeFileSync(path.join(racine, 'android', 'empreintes.txt'), e);
  assert.ok(ecrire(d, racine)); assert.strictEqual(JSON.parse(fs.readFileSync(path.join(d, '.well-known', 'assetlinks.json'), 'utf8'))[0].target.namespace, 'android_app');
});
test('l\'impression Android passe par la page principale (zone isolée)', () => { const c = lire('web/core.js'); assert.ok(/Android/.test(c) && /function printPage/.test(c) && /attachShadow/.test(c)); });
