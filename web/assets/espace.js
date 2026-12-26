/* multisite / espace.js : pastille « espace de travail » toujours visible dans la barre du haut, pour ne jamais confondre l'administrateur de l'éditeur
   et celui d'une entreprise. Extrait de Sijil 3.66. L'espace vient du serveur : « ADMIN » (éditeur) ou le code de l'entreprise.
     var p = MultisiteEspace.pastille(espace, multi);   // null si l'application n'a qu'une entreprise
     if (p) barre.append(MultisiteEspace.noeud(document, p));                                                                                     */
(function (racine) {
  'use strict';
  function pastille(espace, multi) {
    if (!multi || !espace) return null; var ed = String(espace).toUpperCase() === 'ADMIN';
    return { editeur: ed, texte: ed ? 'ÉDITEUR' : String(espace).toUpperCase(), classe: 'espace' + (ed ? ' espace-ed' : ''), titre: ed ? 'Espace de travail actuel : éditeur' : 'Espace de travail actuel : ' + String(espace).toUpperCase() };
  }
  function noeud(doc, p) { var s = doc.createElement('span'); s.className = p.classe; s.title = p.titre; s.textContent = p.texte; return s; }
  racine.MultisiteEspace = { pastille: pastille, noeud: noeud };
  if (typeof module !== 'undefined' && module.exports) module.exports = racine.MultisiteEspace;
})(typeof window !== 'undefined' ? window : (typeof globalThis !== 'undefined' ? globalThis : this));
