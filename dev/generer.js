// Produit web/naim-kb.json à partir de dev/aide.json (source unique de l'aide). Usage : node dev/generer.js
const fs = require('fs'), path = require('path');
const racine = path.join(__dirname, '..');
const lire = f => JSON.parse(fs.readFileSync(path.join(racine, f), 'utf8'));
function construire() {
  const passages = [];
  for (const a of lire('dev/aide.json')) for (const langue of ['fr', 'en', 'ar']) passages.push({ id: a.id, langue, titre: a[langue][0], texte: a[langue][1], url: '#/aide/' + a.id, audience: a.audience });
  return JSON.stringify({ schema: 1, appli: 'nibras', version: lire('web/version.json').version, passages }, null, 1) + '\n';
}
module.exports = construire;
if (require.main === module) fs.writeFileSync(path.join(racine, 'web/naim-kb.json'), construire());
