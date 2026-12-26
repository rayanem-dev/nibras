const test = require('node:test'), assert = require('node:assert'), fs = require('fs'), path = require('path');
const { code, manifeste, assetlinks } = require('../dev/android');
const lire = f => fs.readFileSync(path.join(__dirname, '..', f), 'utf8');

test('application Android alignée sur le site', () => {
  const t = manifeste(), man = JSON.parse(lire('web/manifest.json'));
  assert.strictEqual(t.packageId, 'com.jawladev.nibras'); assert.strictEqual(t.host, 'nibras.jawladev.com');
  assert.strictEqual(t.appVersion, JSON.parse(lire('web/version.json')).version); assert.strictEqual(t.themeColor, man.theme_color);
  assert.strictEqual(t.minSdkVersion, 24); assert.strictEqual(t.splashScreenFadeOutDuration, 300); assert.strictEqual(t.enableSiteSettingsShortcut, true);
  assert.ok(code('2026.12.26.6') < code('2026.12.26.7') && code('2026.12.26.99') < code('2027.01.01.1') && code('2099.12.31.99') < 2100000000);
  assert.strictEqual(manifeste('http://127.0.0.1:8000').iconUrl, 'http://127.0.0.1:8000/icon-512.png');
});
test('aucune clé de signature dans le dépôt, assetlinks seulement avec des empreintes valides', () => {
  assert.ok(!fs.readdirSync(path.join(__dirname, '..', 'android')).some(f => /\.(keystore|jks|p12|pfx)$/i.test(f)));
  assert.strictEqual(assetlinks(lire('android/empreintes.txt')), null); assert.throws(() => assetlinks('AB:CD'));
  const e = Array.from({ length: 32 }, () => 'AB').join(':');
  assert.deepStrictEqual(assetlinks('# x\n' + e.toLowerCase())[0].target.sha256_cert_fingerprints, [e]);
});
