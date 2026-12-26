// Prépare la compilation Android et le fichier assetlinks.json.
//   node dev/android.js manifeste <sortie> [adresseLocale]   version et code tirés de web/version.json
//   node dev/android.js assetlinks <dossier>                 rien si android/empreintes.txt est vide
const fs = require('fs'), path = require('path');
const R = path.join(__dirname, '..');

function code(version) {
  const [a, m, j, n] = version.split('.').map(Number);
  return (a - 2000) * 1000000 + m * 10000 + j * 100 + n;
}
function manifeste(adresse) {
  const t = JSON.parse(fs.readFileSync(path.join(R, 'android/twa-manifest.json'), 'utf8'));
  t.appVersion = JSON.parse(fs.readFileSync(path.join(R, 'web/version.json'), 'utf8')).version;
  t.appVersionCode = code(t.appVersion);
  // Tant que le site n'est pas en ligne, les icônes sont lues sur un serveur local pendant la compilation.
  if (adresse) for (const k of ['iconUrl', 'maskableIconUrl', 'webManifestUrl']) t[k] = t[k].replace('https://nibras.jawladev.com', adresse);
  return t;
}
function assetlinks(texte) {
  const l = texte.split('\n').map(x => x.trim()).filter(x => x && !x.startsWith('#')).map(x => x.toUpperCase());
  if (!l.length) return null;
  for (const e of l) if (!/^([0-9A-F]{2}:){31}[0-9A-F]{2}$/.test(e)) throw new Error('empreinte invalide : ' + e);
  return [{ relation: ['delegate_permission/common.handle_all_urls'], target: { namespace: 'android_app', package_name: 'com.jawladev.nibras', sha256_cert_fingerprints: l } }];
}
module.exports = { code, manifeste, assetlinks };

if (require.main === module) {
  const [action, cible, adresse] = process.argv.slice(2);
  if (action === 'manifeste') fs.writeFileSync(cible, JSON.stringify(manifeste(adresse), null, 2) + '\n');
  else if (action === 'assetlinks') {
    const r = assetlinks(fs.readFileSync(path.join(R, 'android/empreintes.txt'), 'utf8'));
    if (r) { fs.mkdirSync(path.join(cible, '.well-known'), { recursive: true }); fs.writeFileSync(path.join(cible, '.well-known/assetlinks.json'), JSON.stringify(r, null, 2)); }
    else console.log('Aucune empreinte : pas d’assetlinks.json.');
  } else { console.error('action inconnue'); process.exit(1); }
}
