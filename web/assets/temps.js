'use strict';
/* Emploi du temps, appel, absences et cartes d'appel. Le serveur décide de tout ; ces écrans affichent. */

var EDT = { par: 'classe', id: '' }, ALERTES = [], CAMERA = null;
var ETATS = ['present', 'absent', 'retard', 'sorti'];
function hm(m) { return m === null || m === undefined ? '' : Agenda.heure(Number(m)); }
function libelleSeance(s) { return s.cle === 'am' ? t('matin') : s.cle === 'pm' ? t('apres_midi') : (s.libelle || '') + ' ' + hm(s.debut); }
function matiereNom(k) { return L === 'ar' && k.matiere_ar ? k.matiere_ar : k.matiere; }
function imprimer() { return bouton('imprimer', function () { window.print(); }); }
function eteindreCamera() { if (CAMERA) { CAMERA.getTracks().forEach(function (p) { p.stop(); }); CAMERA = null; } }
window.addEventListener('hashchange', eteindreCamera);

/* ----- emploi du temps ----- */
V.emploi = function (arg, z) {
  return api('grille').then(function (g) {
    var listes = bureau() ? charges(['classes', 'matieres', 'enseignants', 'salles', 'affectations', 'annees']) : Promise.resolve(null);
    return listes.then(function (ctx) { dessinerEmploi(z, g, ctx); });
  });
};
function dessinerEmploi(z, g, ctx) {
  var parProf = est('enseignant') && !bureau() && g.fiche;
  if (parProf && !EDT.id) EDT = { par: 'enseignant', id: String(g.fiche) };
  var annee = ctx && ctx.annees.find(function (a) { return Number(a.active); });
  if (ctx) ctx.classes = ctx.classes.filter(function (c) { return annee && String(c.annee_id) === String(annee.id); });
  var champs = { classe: ['classe_id', 'classe'], enseignant: ['enseignant_id', 'enseignant'], salle: ['salle_id', 'salle'] };
  var modes = est('enseignant') || bureau() ? ['classe', 'enseignant', 'salle'] : ['classe'];
  if (modes.indexOf(EDT.par) < 0) EDT = { par: 'classe', id: '' };
  function options() {
    var vu = {};
    if (ctx) return ctx[{ classe: 'classes', enseignant: 'enseignants', salle: 'salles' }[EDT.par]].map(function (x) { return [String(x.id), x.nom]; });
    g.creneaux.forEach(function (k) { var id = k[champs[EDT.par][0]]; if (id) vu[id] = k[champs[EDT.par][1]]; });
    return Object.keys(vu).map(function (id) { return [id, vu[id]]; });
  }
  var corps = h('div', { 'class': 'semaine' }), edition = h('div', null);
  var choixPar = h('select', { 'aria-label': t('voir_par') }, modes.map(function (m) { return h('option', { value: m, selected: m === EDT.par }, t(m)); }));
  var choixId = h('select', { 'aria-label': t('choisir') }), titre = h('h2', null);
  function remplir() {
    var o = options(); choixId.textContent = '';
    if (!o.some(function (x) { return x[0] === EDT.id; })) EDT.id = o.length ? o[0][0] : '';
    o.forEach(function (x) { choixId.append(h('option', { value: x[0], selected: x[0] === EDT.id }, x[1])); });
  }
  function dessiner() {
    var x = options().find(function (o) { return o[0] === EDT.id; }); titre.textContent = x ? t(EDT.par) + ' : ' + x[1] : '';
    var l = g.creneaux.filter(function (k) { return String(k[champs[EDT.par][0]]) === EDT.id; });
    corps.textContent = '';
    g.jours.forEach(function (j) {
      corps.append(carte(t('jour' + j), l.filter(function (k) { return Number(k.jour) === j; }).map(function (k) {
        return h('div', { 'class': 'creneau' }, h('p', null, ltr(hm(k.debut) + ' – ' + hm(k.fin))), h('strong', null, h('bdi', null, matiereNom(k))),
          h('p', { 'class': 'aide' }, [EDT.par !== 'classe' ? k.classe : null, EDT.par !== 'enseignant' ? k.enseignant : null, EDT.par !== 'salle' ? k.salle : null].filter(Boolean).join(' · ')),
          ctx ? h('div', { 'class': 'ligne sans-impression' }, bouton('modifier', function () { edition.textContent = ''; edition.append(carte(t('modifier'), formCreneau(k))); edition.scrollIntoView(); }),
            bouton('supprimer', function () { if (confirm(t('confirmer_suppr'))) api('creneauSupprimer', { id: k.id }).then(function () { FLASH = { cle: 'fait' }; rendre(); }).catch(function () {}); })) : null);
      })));
    });
  }
  function formCreneau(k) {
    var v = k || { classe_id: EDT.par === 'classe' ? EDT.id : '', enseignant_id: EDT.par === 'enseignant' ? EDT.id : '', salle_id: EDT.par === 'salle' ? EDT.id : '' };
    function opts(n) { return ctx[n].map(function (x) { return [x.id, x.nom]; }); }
    var f = formulaire('pile', function (d) {
      return api('creneauEnregistrer', Object.assign({ id: k ? k.id : '' }, d)).then(function (r) { ALERTES = r.alertes; FLASH = { cle: 'fait' }; return rendre(); });
    }, choix('classe', 'classe_id', opts('classes'), v.classe_id, true), choix('matiere', 'matiere_id', opts('matieres'), v.matiere_id, true), choix('enseignant', 'enseignant_id', opts('enseignants'), v.enseignant_id, true),
      choix('salle', 'salle_id', opts('salles'), v.salle_id), choix('jour', 'jour', g.jours.map(function (j) { return [j, t('jour' + j)]; }), v.jour, true),
      champ('heure_debut', 'debut', { type: 'time', required: true, value: hm(v.debut) }), champ('heure_fin', 'fin', { type: 'time', required: true, value: hm(v.fin) }),
      h('div', { 'class': 'ligne' }, valider('enregistrer'), k ? bouton('annuler', function () { edition.textContent = ''; }) : null));
    // L'enseignant et la salle habituels sont proposés quand on choisit la classe et la matière.
    f.addEventListener('change', function (ev) {
      if (ev.target.name !== 'classe_id' && ev.target.name !== 'matiere_id') return;
      var a = ctx.affectations.find(function (a) { return String(a.classe_id) === f.elements.classe_id.value && String(a.matiere_id) === f.elements.matiere_id.value; });
      if (a) f.elements.enseignant_id.value = a.enseignant_id;
      var c = ctx.classes.find(function (c) { return String(c.id) === f.elements.classe_id.value; });
      if (ev.target.name === 'classe_id' && c && c.salle_id) f.elements.salle_id.value = c.salle_id;
    });
    return f;
  }
  choixPar.addEventListener('change', function () { EDT = { par: choixPar.value, id: '' }; remplir(); dessiner(); });
  choixId.addEventListener('change', function () { EDT.id = choixId.value; dessiner(); });
  z.append(h('h1', null, t('emploi')));
  if (ALERTES.length) { z.append(h('div', { 'class': 'consigne', role: 'alert' }, ALERTES.map(function (a) { return h('p', null, t('alerte_' + a)); }))); ALERTES = []; }
  z.append(h('div', { 'class': 'ligne sans-impression' }, modes.length > 1 ? choixPar : null, choixId, imprimer()), titre, corps, edition);
  if (ctx) z.append(h('details', { 'class': 'carte sans-impression' }, h('summary', null, t('ajouter_creneau')), formCreneau(null)));
  if (est('direction')) z.append(h('details', { 'class': 'carte sans-impression' }, h('summary', null, t('reglages_temps')), formulaire('pile', function (d) {
    return api('tempsRegler', d).then(function () { FLASH = { cle: 'fait' }; return rendre(); });
  }, h('p', null, t('jours_classe')), h('div', { 'class': 'ligne' }, [0, 1, 2, 3, 4, 5, 6].map(function (j) { return h('label', { 'class': 'case' }, h('input', { type: 'checkbox', name: 'jours', value: j, checked: g.jours.indexOf(j) >= 0 }), t('jour' + j)); })),
    Object.keys(g.appel).map(function (c) { return choix('appel_' + c, 'appel_' + c, [['demi', t('par_demi_journee')], ['seance', t('par_seance')]], g.appel[c], true); }), valider('enregistrer'))));
  remplir(); dessiner();
}

/* ----- appel ----- */
function listeSeances(r) {
  if (!r.seances.length) return h('p', { 'class': 'aide' }, t('aucune_seance'));
  return h('div', { 'class': 'seances' }, r.seances.map(function (s) {
    return h('a', { 'class': 'bouton seance' + (s.fait ? ' faite' : ''), href: '#/appel/' + s.classe_id + '_' + r.date + '_' + s.cle },
      h('strong', null, h('bdi', null, s.classe)), ' · ', h('bdi', null, libelleSeance(s)), h('span', { 'class': 'aide' }, ' ' + t(s.fait ? 'appel_fait' : 'appel_a_faire')));
  }));
}
var JOUR = '';
V.appel = function (arg, z) {
  if (arg === 'cartes') return vueCartes(z);
  if (arg) return vueAppel(arg.split('_'), z);
  return api('seances', { date: JOUR }).then(function (r) {
    var date = h('input', { type: 'date', value: r.date, max: r.aujourdhui, 'aria-label': t('date'), onchange: function () { JOUR = date.value; rendre(); } });
    z.append(h('h1', null, t('appel')), h('div', { 'class': 'ligne' }, date, bureau() ? h('a', { 'class': 'bouton', href: '#/appel/cartes' }, t('cartes_qr')) : null), carte(null, listeSeances(r)));
  });
};
function vueAppel(p, z) {
  return api('appel', { classe_id: p[0], date: p[1], cle: p[2] }).then(function (r) {
    var s = r.seance, lignes = {}, total = h('p', { 'class': 'aide', role: 'status' });
    function compter() {
      var n = {}; r.eleves.forEach(function (e) { n[lignes[e.id].etat] = (n[lignes[e.id].etat] || 0) + 1; });
      total.textContent = ETATS.map(function (x) { return t('p_' + x) + ' : ' + (n[x] || 0); }).join(' · ');
    }
    var table_ = h('div', null, r.eleves.map(function (e) {
      var l = { etat: e.etat };
      var min = h('input', { type: 'number', min: 0, max: 600, value: e.minutes === null ? '' : e.minutes, placeholder: t('minutes'), 'aria-label': t('minutes') });
      var boutons = ETATS.map(function (x) { return h('button', { type: 'button', 'class': 'etat ' + x, disabled: !s.modifiable, onclick: function () { l.poser(x); compter(); } }, t('p_' + x)); });
      l.poser = function (x) { l.etat = x; boutons.forEach(function (b, i) { b.setAttribute('aria-pressed', ETATS[i] === x ? 'true' : 'false'); }); min.hidden = x !== 'retard'; };
      l.minutes = min; l.jeton = e.jeton; l.ligne = h('div', { 'class': 'appele' }, h('strong', null, h('bdi', null, nomEleve(e))), h('div', { 'class': 'etats', role: 'group', 'aria-label': nomEleve(e) }, boutons), min,
        e.motif ? h('p', { 'class': 'aide' }, t('justifie') + ' : ', h('bdi', null, e.motif)) : null);
      lignes[e.id] = l; l.poser(e.etat);
      return l.ligne;
    }));
    z.append(h('h1', null, h('bdi', null, s.classe + ' · ' + libelleSeance(s))), h('p', null, ltr(s.date), ' · ', h('a', { href: '#/appel' }, t('retour'))));
    if (!s.modifiable) z.append(h('p', { 'class': 'consigne' }, t('err_appel_clos')));
    else if (r.eleves.length) z.append(lecteur(r.eleves, lignes, compter));
    z.append(carte(null, total, r.eleves.length ? table_ : h('p', { 'class': 'aide' }, t('vide'))));
    if (s.modifiable && r.eleves.length) z.append(formulaire('pile', function () {
      return api('appelEnregistrer', { classe_id: s.classe_id, date: s.date, cle: s.cle, presences: r.eleves.map(function (e) { return { id: e.id, etat: lignes[e.id].etat, minutes: lignes[e.id].minutes.value }; }) })
        .then(function () { eteindreCamera(); FLASH = { cle: 'appel_enregistre' }; aller('#/appel'); });
    }, valider('enregistrer_appel')));
    compter();
  });
}
/* Lecture des cartes : la caméra quand le navigateur sait lire un QR (Android), sinon la saisie du code (douchette). */
function lecteur(eleves, lignes, compter) {
  var actif = false, message = h('p', { role: 'status' }), video = h('video', { playsinline: true, muted: true, hidden: true });
  function lire(texte) {
    var jeton = String(texte).trim().replace(/^NIB:/, '');
    var e = eleves.find(function (x) { return x.jeton && x.jeton === jeton; });
    if (!e) { message.textContent = t('carte_inconnue'); return; }
    lignes[e.id].poser('present'); message.textContent = '✓ ' + nomEleve(e); compter();
  }
  var saisie = h('input', { dir: 'ltr', 'aria-label': t('code_carte'), placeholder: t('code_carte'), onkeydown: function (ev) { if (ev.key === 'Enter') { ev.preventDefault(); lire(saisie.value); saisie.value = ''; } } });
  function camera() {
    if (!('BarcodeDetector' in window) || !navigator.mediaDevices) { message.textContent = t('camera_absente'); return; }
    navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } }).then(function (flux) {
      eteindreCamera(); CAMERA = flux; video.srcObject = flux; video.hidden = false; video.play();
      var det = new window.BarcodeDetector({ formats: ['qr_code'] }), dernier = '';
      (function chercher() {
        if (CAMERA !== flux || !video.isConnected) { eteindreCamera(); return; }
        det.detect(video).then(function (c) { if (c.length && c[0].rawValue !== dernier) { dernier = c[0].rawValue; lire(dernier); } }).catch(function () {}).then(function () { setTimeout(chercher, 300); });
      })();
    }).catch(function () { message.textContent = t('camera_refusee'); });
  }
  var zone = h('div', { hidden: true }, h('p', { 'class': 'aide' }, t('qr_aide')), video, h('div', { 'class': 'ligne' }, bouton('ouvrir_camera', camera), saisie), message);
  return carte(null, bouton('appel_qr', function () {
    if (actif || !confirm(t('qr_confirmer'))) return;
    actif = true; zone.hidden = false; eleves.forEach(function (e) { lignes[e.id].poser('absent'); }); compter();
  }), zone);
}

/* ----- cartes d'appel ----- */
function dessinQr(texte) {
  var q = window.qrcode(0, 'M'); q.addData(texte); q.make();
  var n = q.getModuleCount(), ns = 'http://www.w3.org/2000/svg', svg = document.createElementNS(ns, 'svg'), d = '';
  for (var r = 0; r < n; r++) for (var c = 0; c < n; c++) if (q.isDark(r, c)) d += 'M' + (c + 4) + ' ' + (r + 4) + 'h1v1h-1z';
  svg.setAttribute('viewBox', '0 0 ' + (n + 8) + ' ' + (n + 8)); svg.setAttribute('class', 'qr'); svg.setAttribute('role', 'img'); svg.setAttribute('aria-label', 'QR');
  var fond = document.createElementNS(ns, 'rect'); fond.setAttribute('width', '100%'); fond.setAttribute('height', '100%'); fond.setAttribute('fill', '#fff');
  var p = document.createElementNS(ns, 'path'); p.setAttribute('d', d); p.setAttribute('fill', '#000'); svg.append(fond, p);
  return svg;
}
var CLASSE_CARTES = '';
function vueCartes(z) {
  return Promise.all([liste('classes'), liste('annees')]).then(function (r) {
    var annee = r[1].find(function (a) { return Number(a.active); }), classes = r[0].filter(function (c) { return annee && String(c.annee_id) === String(annee.id); });
    var sel = h('select', { 'aria-label': t('classe') }, h('option', { value: '' }, t('choisir')), classes.map(function (c) { return h('option', { value: c.id, selected: String(c.id) === CLASSE_CARTES }, c.nom); }));
    var corps = h('div', { 'class': 'cartes' });
    function dessiner() {
      corps.textContent = ''; CLASSE_CARTES = sel.value;
      if (!sel.value) return Promise.resolve();
      return api('cartes', { classe_id: sel.value }).then(function (x) {
        x.cartes.forEach(function (e) {
          corps.append(h('figure', null, h('div', { 'class': 'carte-qr' }, dessinQr('NIB:' + e.jeton), ltr(e.matricule)), h('figcaption', null, h('bdi', null, nomEleve(e))),
            h('div', { 'class': 'sans-impression' }, bouton('renouveler', function () { if (confirm(t('renouveler_confirmer'))) api('carteRenouveler', { eleve_id: e.id }).then(dessiner).catch(function () {}); }))));
        });
      });
    }
    sel.addEventListener('change', function () { dessiner().catch(function () {}); });
    z.append(h('h1', null, t('cartes_qr')), h('p', { 'class': 'sans-impression' }, h('a', { href: '#/appel' }, t('retour'))), h('p', { 'class': 'aide sans-impression' }, t('cartes_aide')),
      h('div', { 'class': 'ligne sans-impression' }, sel, imprimer()), corps);
    return dessiner();
  });
}

/* ----- absences ----- */
function etatTexte(a) { return t('p_' + a.etat) + (a.etat === 'retard' && a.minutes !== null ? ' (' + a.minutes + ' ' + t('minutes') + ')' : ''); }
function numeroInternational(tel) {
  var n = tel.replace(/\D/g, '');
  if (tel.trim()[0] === '+') return n;
  if (n.slice(0, 2) === '00') return n.slice(2);
  return n[0] === '0' ? '213' + n.slice(1) : n; // numéros algériens
}
/* Message préparé, que l'école envoie elle-même. Ni motif, ni santé, ni note. */
function prevenir(a) {
  return liensMessage(a.responsable, t('msg_absence').replace('{eleve}', nomEleve(a)).replace('{etat}', t('p_' + a.etat)).replace('{date}', a.date).replace('{ecole}', ME.ecole));
}
function liensMessage(resp, texte) {
  if (!resp) return null;
  return h('div', { 'class': 'ligne' }, h('span', { 'class': 'aide' }, resp.nom),
    resp.telephone ? h('a', { 'class': 'bouton', target: '_blank', rel: 'noopener', href: 'https://wa.me/' + numeroInternational(resp.telephone) + '?text=' + encodeURIComponent(texte) }, 'WhatsApp') : null,
    resp.email ? h('a', { 'class': 'bouton', href: 'mailto:' + encodeURIComponent(resp.email).replace('%40', '@') + '?subject=' + encodeURIComponent(ME.ecole) + '&body=' + encodeURIComponent(texte) }, t('email')) : null);
}
var PERIODE = {};
V.absences = function (arg, z) {
  return api('absences', PERIODE).then(function (r) {
    z.append(h('h1', null, t('absences')), formulaire('ligne', function (d) { PERIODE = d; return rendre(); },
      champ('du', 'du', { type: 'date', value: r.du, required: true }), champ('au', 'au', { type: 'date', value: r.au, required: true }), valider('afficher')));
    if (!r.absences.length) { z.append(carte(null, h('p', { 'class': 'aide' }, t('vide')))); return; }
    r.absences.forEach(function (a) {
      z.append(carte(null, h('p', null, h('strong', null, h('a', { href: '#/eleve/' + a.eleve_id }, h('bdi', null, nomEleve(a)))), ' · ', h('bdi', null, a.classe)),
        h('p', null, ltr(a.date), ' · ', h('bdi', null, libelleSeance(a)), ' · ', h('strong', null, etatTexte(a)), ' · ', t(Number(a.justifie) ? 'justifie' : 'non_justifie')),
        a.motif_parent && !Number(a.justifie) ? h('p', { 'class': 'demo' }, t('motif_envoye') + ' : ', h('bdi', null, a.motif_parent)) : null,
        formulaire('ligne', function (d) { return api('justifier', { seance_id: a.seance_id, eleve_id: a.eleve_id, motif: d.motif }).then(function () { FLASH = { cle: 'fait' }; return rendre(); }); },
          h('input', { name: 'motif', maxlength: 200, value: a.motif || a.motif_parent || '', 'aria-label': t('motif'), placeholder: t('motif') }), valider('justifier')),
        prevenir(a)));
    });
  });
};
function carteAbsences(l) {
  if (!l.length) return null;
  return carte(t('absences'), table([t('date'), t('classe'), t('etat'), t('justification')], l.map(function (a) {
    var suite = Number(a.justifie) ? t('justifie') : a.motif_parent ? h('span', null, t('motif_envoye') + ' : ', h('bdi', null, a.motif_parent)) : t('non_justifie');
    // Le parent propose un motif ; l'école décide.
    if (!Number(a.justifie) && est('parent') && !bureau()) suite = h('div', null, suite, formulaire('ligne', function (d) {
      return api('motifProposer', { seance_id: a.seance_id, eleve_id: a.eleve_id, motif: d.motif }).then(function () { FLASH = { cle: 'fait' }; return rendre(); });
    }, h('input', { name: 'motif', maxlength: 200, required: true, 'aria-label': t('motif_propose'), placeholder: t('motif_propose') }), valider('envoyer')));
    return [ltr(a.date), h('bdi', null, libelleSeance(a)), etatTexte(a), suite];
  })));
}
