'use strict';
/* Écrans de l'école : élèves, dossier, import, structure, enseignants. Utilise les aides d'app.js. */

/* Description des listes : [champ, clé de texte, type, argument]. Le serveur refait tous les contrôles. */
var LISTES = {
  periodes: [['annee_id', 'annee', 'ref', 'annees'], ['nom', 'nom', 'text'], ['ordre', 'ordre', 'number']],
  types_eval: [['nom', 'nom', 'text'], ['poids', 'poids', 'number']],
  disponibilites: [['enseignant_id', 'enseignant', 'ref', 'enseignants'], ['jour', 'jour', 'jour'], ['debut', 'heure_debut', 'heure'], ['fin', 'heure_fin', 'heure']],
  annees: [['libelle', 'annee', 'text'], ['debut', 'debut', 'date'], ['fin', 'fin', 'date'], ['active', 'active', 'oui']],
  niveaux: [['nom', 'nom', 'text'], ['cycle', 'cycle', 'choix', ['maternelle', 'primaire', 'moyen', 'secondaire']], ['ordre', 'ordre', 'number']],
  salles: [['nom', 'nom', 'text'], ['capacite', 'capacite', 'number']],
  matieres: [['nom', 'nom', 'text'], ['nom_ar', 'nom_ar', 'text']],
  classes: [['nom', 'nom', 'text'], ['annee_id', 'annee', 'ref', 'annees'], ['niveau_id', 'niveau', 'ref', 'niveaux'], ['capacite', 'capacite', 'number'], ['salle_id', 'salle', 'ref', 'salles'], ['enseignant_id', 'prof_principal', 'ref', 'enseignants']],
  coefficients: [['niveau_id', 'niveau', 'ref', 'niveaux'], ['matiere_id', 'matiere', 'ref', 'matieres'], ['coefficient', 'coefficient', 'number'], ['heures', 'heures', 'number']],
  affectations: [['classe_id', 'classe', 'ref', 'classes'], ['matiere_id', 'matiere', 'ref', 'matieres'], ['enseignant_id', 'enseignant', 'ref', 'enseignants']],
  enseignants: [['nom', 'nom', 'text'], ['telephone', 'telephone', 'tel'], ['email', 'email', 'email'], ['heures', 'heures', 'number'], ['utilisateur_id', 'compte_lie', 'compte', 'enseignant']]
};
function est(r) { return ME.roles.indexOf(r) >= 0; }
function bureau() { return est('direction') || est('secretariat'); }
function nomDe(x) { return x.libelle || x.nom; }
function liste(n) { return api('liste', { liste: n }).then(function (r) { return r.lignes; }); }

function choix(cle, nom, options, valeur, obligatoire) {
  var s = h('select', { name: nom, required: obligatoire }, h('option', { value: '' }, '—'), options.map(function (o) { return h('option', { value: o[0], selected: String(o[0]) === String(valeur === null || valeur === undefined ? '' : valeur) }, o[1]); }));
  return h('label', null, t(cle), s);
}
function entree(cle, nom, type, valeur, obligatoire) {
  return champ(cle, nom, { type: type, value: valeur === null || valeur === undefined ? '' : valeur, required: obligatoire, min: type === 'number' ? 0 : null, dir: type === 'email' || type === 'tel' ? 'ltr' : nom.slice(-3) === '_ar' ? 'rtl' : null });
}
function coche(cle, nom, oui) { return h('label', { 'class': 'case' }, h('input', { type: 'checkbox', name: nom, value: '1', checked: !!Number(oui) }), t(cle)); }
function telecharger(nom, objet) {
  var a = h('a', { href: URL.createObjectURL(new Blob([JSON.stringify(objet, null, 2)], { type: 'application/json' })), download: nom }); document.body.append(a); a.click(); a.remove();
}

/* Un bloc « liste + formulaire » pour une table simple. ctx contient les lignes des listes liées. */
function bloc(nom, ctx, modifiable) {
  var defs = LISTES[nom], zone = h('div', null);
  function texte(d, v) {
    if (d[2] === 'ref' || d[2] === 'compte') { var x = (ctx[d[2] === 'compte' ? 'comptes' : d[3]] || []).find(function (l) { return String(l.id) === String(v); }); return x ? h('bdi', null, nomDe(x)) : '—'; }
    if (d[2] === 'choix') return t(v);
    if (d[2] === 'jour') return t('jour' + v);
    if (d[2] === 'heure') return ltr(hm(v));
    if (d[2] === 'oui') return Number(v) ? '✓' : '—';
    return v === null || v === '' ? '—' : h('bdi', null, String(v));
  }
  function form(ligne) {
    var champs = defs.filter(function (d) { return d[2] !== 'compte' || est('direction'); }).map(function (d) {
      var v = ligne ? ligne[d[0]] : (d[0] === 'annee_id' ? ((ctx.annees || []).find(function (a) { return Number(a.active); }) || {}).id : null);
      var requis = ['libelle', 'debut', 'fin', 'cycle', 'niveau_id', 'annee_id', 'matiere_id', 'classe_id', 'coefficient', 'poids'].indexOf(d[0]) >= 0 || (d[0] === 'nom') || (nom === 'affectations' && d[0] === 'enseignant_id');
      if (d[2] === 'jour') return choix(d[1], d[0], [0, 1, 2, 3, 4, 5, 6].map(function (j) { return [j, t('jour' + j)]; }), v, true);
      if (d[2] === 'heure') return champ(d[1], d[0], { type: 'time', required: true, value: hm(v) });
      if (d[2] === 'choix') return choix(d[1], d[0], d[3].map(function (o) { return [o, t(o)]; }), v, requis);
      if (d[2] === 'ref' || d[2] === 'compte') return choix(d[1], d[0], (ctx[d[2] === 'compte' ? 'comptes' : d[3]] || []).map(function (l) { return [l.id, nomDe(l)]; }), v, requis);
      if (d[2] === 'oui') return coche(d[1], d[0], v);
      return entree(d[1], d[0], d[2], v, requis);
    });
    return formulaire('pile', function (donnees) {
      return api('enregistrer', Object.assign({ liste: nom, id: ligne ? ligne.id : '' }, donnees)).then(function () { FLASH = { cle: 'fait' }; return rendre(); });
    }, champs, h('div', { 'class': 'ligne' }, valider(ligne ? 'enregistrer' : 'ajouter'), ligne ? bouton('annuler', function () { zone.textContent = ''; }) : null));
  }
  var lignes = ctx[nom] || [];
  return carte(t('l_' + nom),
    lignes.length ? table(defs.map(function (d) { return t(d[1]); }).concat(modifiable ? [''] : []), lignes.map(function (l) {
      var c = defs.map(function (d) { return texte(d, l[d[0]]); });
      if (modifiable) c.push(h('div', { 'class': 'ligne' }, bouton('modifier', function () { zone.textContent = ''; zone.append(h('h2', null, t('modifier')), form(l)); zone.scrollIntoView(); }),
        bouton('supprimer', function () { if (confirm(t('confirmer_suppr'))) api('supprimer', { liste: nom, id: l.id }).then(function () { FLASH = { cle: 'fait' }; rendre(); }).catch(function () {}); })));
      return c;
    })) : h('p', { 'class': 'aide' }, t('vide')),
    zone, modifiable ? h('details', null, h('summary', null, t('ajouter')), form(null)) : null);
}
function charges(noms) { return Promise.all(noms.map(liste)).then(function (r) { var c = {}; noms.forEach(function (n, i) { c[n] = r[i]; }); return c; }); }

V.structure = function (arg, z) {
  var noms = ['annees', 'niveaux', 'salles', 'matieres', 'classes', 'coefficients', 'affectations'];
  return charges(noms.concat(bureau() ? ['enseignants'] : [])).then(function (ctx) {
    z.append(h('h1', null, t('structure')), h('p', { 'class': 'aide' }, t('structure_aide')));
    noms.forEach(function (n) { z.append(bloc(n, ctx, bureau())); });
  });
};
V.enseignants = function (arg, z) {
  return Promise.all([liste('enseignants'), api('comptesLies', { role: 'enseignant' }), liste('disponibilites')]).then(function (r) {
    var ctx = { enseignants: r[0], comptes: r[1].comptes, disponibilites: r[2] };
    z.append(h('h1', null, t('enseignants')), bloc('enseignants', ctx, true), bloc('disponibilites', ctx, true));
  });
};

/* ----- élèves ----- */
function nomEleve(e) { return L === 'ar' && e.nom_ar ? e.nom_ar + ' ' + (e.prenom_ar || '') : e.nom + ' ' + e.prenom; }
V.eleves = function (arg, z) {
  return api('eleves').then(function (r) {
    var rech = h('input', { type: 'search', 'aria-label': t('rechercher'), placeholder: t('rechercher') }), corps = h('div', null);
    var classes = []; r.eleves.forEach(function (e) { if (e.classe && classes.indexOf(e.classe) < 0) classes.push(e.classe); });
    var filtre = h('select', { 'aria-label': t('classe') }, h('option', { value: '' }, t('toutes_classes')), classes.sort().map(function (c) { return h('option', { value: c }, c); }));
    function dessiner() {
      var q = rech.value.trim().toLowerCase();
      var l = r.eleves.filter(function (e) { return (!filtre.value || e.classe === filtre.value) && (!q || [e.nom, e.prenom, e.nom_ar, e.prenom_ar, e.matricule].join(' ').toLowerCase().indexOf(q) >= 0); });
      corps.textContent = '';
      corps.append(l.length ? table([t('nom'), t('classe'), t('matricule'), t('etat')], l.map(function (e) {
        return [h('a', { href: '#/eleve/' + e.id }, h('bdi', null, nomEleve(e))), e.classe ? h('bdi', null, e.classe) : '—', ltr(e.matricule), t('e_' + e.etat)];
      })) : h('p', { 'class': 'aide' }, t('vide')));
    }
    rech.addEventListener('input', dessiner); filtre.addEventListener('change', dessiner);
    z.append(h('h1', null, t(menuEleves())), carte(null, h('div', { 'class': 'ligne' }, rech, filtre,
      bureau() ? h('a', { 'class': 'bouton p', href: '#/eleve/nouveau' }, t('nouvel_eleve')) : null, bureau() ? h('a', { 'class': 'bouton', href: '#/importer' }, t('importer')) : null,
      est('direction') && !ME.demo ? bouton('exporter_ecole', function () { api('exporter').then(function (x) { telecharger('nibras-' + ME.espace + '.json', x.donnees); }).catch(function () {}); }) : null)), carte(null, corps));
    dessiner();
  });
};
function menuEleves() { return !bureau() && !est('comptable') && !est('enseignant') ? 'mes_enfants' : 'eleves'; }

function formEleve(e, classes) {
  return formulaire('pile', function (d) {
    return api('eleveEnregistrer', Object.assign({ id: e.id || '' }, d)).then(function (r) { FLASH = { cle: 'fait' }; if (e.id) return rendre(); aller('#/eleve/' + r.id); });
  }, entree('nom_famille', 'nom', 'text', e.nom, true), entree('prenom', 'prenom', 'text', e.prenom, true), entree('nom_famille_ar', 'nom_ar', 'text', e.nom_ar), entree('prenom_ar', 'prenom_ar', 'text', e.prenom_ar),
    choix('sexe', 'sexe', [['f', t('sexe_f')], ['m', t('sexe_m')]], e.sexe, true), entree('naissance', 'naissance', 'date', e.naissance, true),
    choix('classe', 'classe_id', classes.map(function (c) { return [c.id, c.nom]; }), e.classe_id), choix('regime', 'regime', [['externe', t('externe')], ['demi_pensionnaire', t('demi_pensionnaire')]], e.regime || 'externe', true),
    choix('etat', 'etat', ['preinscrit', 'inscrit', 'sorti', 'archive'].map(function (x) { return [x, t('e_' + x)]; }), e.etat || 'inscrit', true),
    entree('entree', 'entree', 'date', e.entree), entree('sortie', 'sortie', 'date', e.sortie),
    h('label', null, t('consigne'), h('textarea', { name: 'consigne', maxlength: 500, rows: 2 }, e.consigne || '')), h('p', { 'class': 'aide' }, t('consigne_aide')), valider('enregistrer'));
}
function formResponsable(eleve, r, comptes, fermer) {
  return formulaire('pile', function (d) {
    return api('responsableEnregistrer', Object.assign({ eleve_id: eleve, id: r.id || '' }, d)).then(function () { FLASH = { cle: 'fait' }; return rendre(); });
  }, entree('nom', 'nom', 'text', r.nom, true), choix('lien_parente', 'lien', ['mere', 'pere', 'tuteur', 'autre'].map(function (x) { return [x, t(x)]; }), r.lien, true),
    entree('telephone', 'telephone', 'tel', r.telephone), entree('email', 'email', 'email', r.email),
    est('direction') && comptes ? choix('compte_parent', 'utilisateur_id', comptes.map(function (c) { return [c.id, c.nom]; }), r.utilisateur_id) : null,
    coche('recuperation', 'recuperation', r.id ? r.recuperation : 1), coche('payeur', 'payeur', r.payeur), h('div', { 'class': 'ligne' }, valider('enregistrer'), fermer ? bouton('annuler', fermer) : null));
}
function detail(cle, valeur) { return valeur ? h('p', null, h('span', { 'class': 'aide' }, t(cle) + ' : '), h('bdi', null, String(valeur))) : null; }

V.eleve = function (id, z) {
  if (id === 'nouveau' && bureau()) return liste('classes').then(function (classes) { z.append(h('h1', null, t('nouvel_eleve')), carte(null, formEleve({}, classes))); });
  return api('dossier', { id: id }).then(function (r) {
    var e = r.eleve;
    return Promise.all([bureau() ? liste('classes') : [], est('direction') ? api('comptesLies', { role: 'parent' }).then(function (x) { return x.comptes; }) : null]).then(function (x) {
      var zone = h('div', null);
      z.append(h('h1', null, h('bdi', null, nomEleve(e))), h('p', null, h('a', { href: '#/eleves' }, t('retour'))),
        carte(t('dossier'), detail('matricule', e.matricule), detail('classe', e.classe), detail('naissance', e.naissance), detail('etat', t('e_' + e.etat)),
          e.consigne ? h('p', { 'class': 'consigne' }, t('consigne') + ' : ', h('bdi', null, e.consigne)) : null, h('p', { 'class': 'aide' }, t('consulte_journal'))));
      if (bureau()) z.append(h('details', { 'class': 'carte' }, h('summary', null, t('modifier')), formEleve(e, x[0])));
      if (r.responsables.length || bureau()) {
        z.append(carte(t('responsables'), r.responsables.map(function (p) {
          return h('div', { 'class': 'personne' }, h('strong', null, h('bdi', null, p.nom)), ' · ' + t(p.lien), p.telephone ? h('p', null, ltr(p.telephone)) : null, p.email ? h('p', null, ltr(p.email)) : null,
            bureau() ? h('div', { 'class': 'ligne' }, bouton('modifier', function () { zone.textContent = ''; zone.append(formResponsable(e.id, p, x[1], function () { zone.textContent = ''; })); zone.scrollIntoView(); }),
              bouton('retirer', function () { if (confirm(t('confirmer_suppr'))) api('responsableRetirer', { eleve_id: e.id, id: p.id }).then(function () { FLASH = { cle: 'fait' }; rendre(); }).catch(function () {}); })) : null);
        }), r.responsables.length ? null : h('p', { 'class': 'aide' }, t('vide')), zone, bureau() ? h('details', null, h('summary', null, t('ajouter')), formResponsable(e.id, {}, x[1])) : null));
      }
      var absences = carteAbsences(r.absences); if (absences) z.append(absences);
      if (est('direction') && !ME.demo) {
        z.append(h('details', { 'class': 'carte' }, h('summary', null, t('donnees_dossier')),
          bouton('exporter_dossier', function () { api('exporter', { id: e.id }).then(function (d) { telecharger('nibras-' + e.matricule + '.json', d.donnees); }).catch(function () {}); }),
          h('p', null, t('suppr_avert'), ' ', ltr(e.matricule)), formulaire('pile', function (d) {
            return api('eleveSupprimer', { id: e.id, confirme: d.confirme }).then(function () { FLASH = { cle: 'fait' }; aller('#/eleves'); });
          }, h('input', { name: 'confirme', required: true, dir: 'ltr', 'aria-label': t('matricule') }), valider('supprimer'))));
      }
    });
  });
};

V.importer = function (arg, z) {
  var texte = '', resultat = h('div', { id: 'resultat' });
  function lancer(appliquer) {
    return api('importer', { csv: texte, appliquer: appliquer ? 1 : 0 }).then(function (r) {
      resultat.textContent = '';
      if (r.applique) { resultat.append(h('p', { 'class': 'ok-bloc' }, t('importe') + ' ', ltr(r.total))); return; }
      resultat.append(carte(t('apercu'), h('p', null, t('lignes') + ' : ', ltr(r.total)), table([t('nom_famille'), t('prenom'), t('classe')], r.apercu),
        r.erreurs.length ? table([t('ligne'), t('erreur')], r.erreurs.map(function (x) { return [ltr(x.ligne), t(TEXTES['err_' + x.err] ? 'err_' + x.err : 'err_champ')]; })) : bouton('confirmer_import', function () { lancer(true).catch(function () {}); }, true)));
    });
  }
  z.append(h('h1', null, t('importer')), carte(null, h('p', null, t('import_aide')), h('p', { 'class': 'casse' }, ltr('nom;prenom;sexe;naissance;classe;nom_ar;prenom_ar;responsable;lien;telephone;email')),
    h('input', { type: 'file', accept: '.csv,text/csv', 'aria-label': t('fichier'), onchange: function (ev) {
      var f = ev.target.files[0]; resultat.textContent = '';
      if (!f) return; if (f.size > 200000) { dire('err_import_trop', true); return; }
      f.text().then(function (x) { texte = x; return lancer(false); }).catch(function () {});
    } })), resultat);
  return Promise.resolve();
};

/* ----- accueil et démonstration ----- */
function maJournee(z) {
  return api('seances', {}).then(function (r) { z.append(carte(t('ma_journee'), listeSeances(r))); });
}
function tableauDeBord(z) {
  return api('chiffres').then(function (r) {
    z.append(h('div', { 'class': 'grille' }, carte(null, h('p', { 'class': 'aide' }, t('eleves_inscrits')), h('p', { 'class': 'chiffre' }, ltr(r.eleves))), carte(null, h('p', { 'class': 'aide' }, t('enseignants')), h('p', { 'class': 'chiffre' }, ltr(r.enseignants)))),
      carte(t('remplissage'), r.classes.length ? table([t('classe'), t('effectif'), t('capacite')], r.classes.map(function (c) { return [h('bdi', null, c.nom), ltr(c.effectif), c.capacite ? ltr(c.capacite) : '—']; })) : h('p', { 'class': 'aide' }, t('commencer'))));
  });
}
function barreDemo() {
  if (!ME || !ME.demo) return null;
  return h('div', { 'class': 'demo' }, h('strong', null, t('demo')), ' ' + t('demo_fictif') + ' ', h('label', null, t('voir_comme') + ' ', h('select', { onchange: function (ev) {
    api('demoRole', { role: ev.target.value }).then(function (r) { ME = r.utilisateur; CSRF = r.csrf; aller('#/'); }).catch(function () {});
  } }, ['direction', 'secretariat', 'enseignant', 'comptable', 'parent'].map(function (x) { return h('option', { value: x, selected: ME.roles[0] === x }, t(x)); }))),
    ' ', h('a', { href: 'https://jawladev.com/#nibras/essai', rel: 'noopener' }, t('demander_evaluation')));
}
