/* Agenda : chevauchement de créneaux, équivalent JS exact de serveur/Creneaux.php (même résultat, mêmes cas limites).
   Brique de lib (agenda/), copiée telle quelle. Sans dépendance, sans base. Source : Lamsa (web/src/Creneaux.php).
   - Un créneau est [debut, fin[ en minutes : deux créneaux qui se touchent ne sont pas en conflit.
   - Une prestation : duree, avec un temps de pose facultatif [pose_debut, pose_debut + pose[ pendant lequel l'employée est libre ;
     le poste (fauteuil, cabine) reste occupé du début à la fin.
   - occupation(debut, lignes) -> [plages où l'employée est occupée, fin du rendez-vous] ; chevauche(a, b) -> booléen.
   Le serveur décide toujours (PHP) ; ce fichier sert à l'affichage (signaler un conflit avant l'envoi). */
(function (root) {
  "use strict";
  function occupation(debut, lignes) {
    var occ = [], t = debut | 0;
    (lignes || []).forEach(function (l) {
      var d = parseInt(l.duree, 10) || 0, pose = parseInt(l.pose, 10) || 0, pd = parseInt(l.pose_debut, 10) || 0;
      var parts = pose > 0 ? [[t, t + pd], [t + pd + pose, t + d]] : [[t, t + d]];
      parts.forEach(function (p) {
        var a = p[0], b = p[1];
        if (b <= a) return;
        if (occ.length && occ[occ.length - 1][1] >= a) occ[occ.length - 1][1] = b;
        else occ.push([a, b]);
      });
      t += d;
    });
    return [occ, t];
  }
  function chevauche(a, b) {
    for (var i = 0; i < a.length; i++) for (var j = 0; j < b.length; j++) if (a[i][0] < b[j][1] && b[j][0] < a[i][1]) return true;
    return false;
  }
  /* Aides d'affichage (JS seulement) : « 10:30 » <-> 630 minutes. */
  function minutes(hhmm) { var m = /^(\d{1,2}):(\d{2})$/.exec(String(hhmm)); return m ? (+m[1]) * 60 + (+m[2]) : NaN; }
  function heure(min) { min = Math.round(min); var h = Math.floor(min / 60), m = min % 60; return (h < 10 ? "0" : "") + h + ":" + (m < 10 ? "0" : "") + m; }
  var API = { version: "1.0.0", occupation: occupation, chevauche: chevauche, minutes: minutes, heure: heure };
  root.Agenda = API;
  if (typeof module !== "undefined" && module.exports) module.exports = API;
})(typeof window !== "undefined" ? window : globalThis);
