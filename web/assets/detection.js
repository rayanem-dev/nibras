/* multisite / detection.js : complète le code entreprise pendant la saisie (dès la 3e lettre, si UNE seule entreprise correspond).
   Extrait de Sijil 3.65. Aucune dépendance. L'application fournit « appeler(texte) » qui interroge son serveur (point d'accès public, voir serveur/Detection.php)
   et renvoie une promesse de { code, nom } ou null.
     MultisiteDetection.lier(champCode, appeler, function (e) { titre.textContent = e.nom; });                                                        */
(function (racine) {
  'use strict';
  function lier(champ, appeler, trouve, options) {
    var o = options || {}; var min = o.min || 3; var delai = o.delai === undefined ? 250 : o.delai; var reserves = (o.reserves || ['ADMIN']).map(function (x) { return String(x).toUpperCase(); });
    var minuteur = null; var dernier = '';
    champ.addEventListener('input', function () {
      clearTimeout(minuteur); var q = String(champ.value || '').trim();
      if (q.length < min || reserves.indexOf(q.toUpperCase()) >= 0 || q === dernier) return;
      minuteur = setTimeout(function () {
        Promise.resolve(appeler(q)).then(function (r) {
          if (!r || String(champ.value || '').trim() !== q) return; // réponse périmée : l'utilisateur a continué à taper
          dernier = r.code; champ.value = r.code; if (trouve) trouve(r);
        }).catch(function () { /* silencieux : la saisie reste libre */ });
      }, delai);
    });
  }
  racine.MultisiteDetection = { lier: lier };
  if (typeof module !== 'undefined' && module.exports) module.exports = racine.MultisiteDetection;
})(typeof window !== 'undefined' ? window : (typeof globalThis !== 'undefined' ? globalThis : this));
