'use strict';
/* Notes, appréciations et bulletins. Les moyennes viennent du serveur. */
var NS = { classe: '', periode: '' };
function matiereDe(m) { return L === 'ar' && m.matiere_ar ? m.matiere_ar : m.nom_ar && L === 'ar' ? m.nom_ar : m.matiere || m.nom; }
function nombre(n) { return n === null || n === undefined ? '—' : ltr(Number(n).toFixed(2)); }
function choisirClasse(ctx, suite) {
  if (!ctx.classes.some(function (c) { return String(c.id) === NS.classe; })) NS.classe = ctx.classes.length ? String(ctx.classes[0].id) : '';
  if (!ctx.periodes.some(function (p) { return String(p.id) === NS.periode; })) NS.periode = ctx.periodes.length ? String(ctx.periodes[0].id) : '';
  function select(cle, l) {
    var s = h('select', { 'aria-label': t(cle), onchange: function () { NS[cle] = s.value; suite(); } }, l.map(function (x) { return h('option', { value: x.id, selected: String(x.id) === NS[cle] }, x.nom); }));
    return s;
  }
  return h('div', { 'class': 'ligne sans-impression' }, select('classe', ctx.classes), select('periode', ctx.periodes));
}

V.notes = function (arg, z) {
  if (arg && arg[0] === 'e') return vueEvaluation(arg.slice(2), z);
  if (arg && arg[0] === 'a') return vueAppreciations(arg.split('_'), z);
  return api('notesContexte').then(function (ctx) {
    z.append(h('h1', null, t('notes')));
    if (!ctx.classes.length || !ctx.periodes.length) { z.append(carte(null, h('p', { 'class': 'aide' }, t('notes_vide')))); if (est('direction')) reglagesNotes(z, ctx); return; }
    var corps = h('div', null);
    function dessiner() {
      var c = ctx.classes.find(function (x) { return String(x.id) === NS.classe; });
      return api('notesClasse', { classe_id: NS.classe, periode_id: NS.periode }).then(function (r) {
        corps.textContent = '';
        var etat = carte(null, h('p', null, t('etat') + ' : ', h('strong', null, t('n_' + r.etat)), r.publie_le ? h('span', null, ' · ', ltr(r.publie_le.slice(0, 10))) : null));
        if (est('direction')) etat.append(h('div', { 'class': 'ligne' }, [['saisie', 'rouvrir'], ['valide', 'valider_notes'], ['publie', r.etat === 'publie' ? 'republier' : 'publier']].filter(function (x) { return x[0] !== r.etat || x[0] === 'publie'; }).map(function (x) {
          return bouton(x[1], function () { if (confirm(t(x[1] + '_confirmer'))) api('notesEtat', { classe_id: NS.classe, periode_id: NS.periode, etat: x[0] }).then(function () { FLASH = { cle: 'fait' }; rendre(); }).catch(function () {}); }, x[0] === 'publie');
        })));
        corps.append(etat);
        if (!c.bareme) corps.append(carte(null, h('p', { 'class': 'aide' }, t('err_sans_note'))));
        c.matieres.forEach(function (m) {
          var evals = r.evaluations.filter(function (v) { return String(v.matiere_id) === String(m.id); });
          corps.append(carte(matiereDe(m), evals.map(function (v) {
            return h('a', { 'class': 'bouton seance', href: '#/notes/e_' + v.id }, t(v.type) === v.type ? h('bdi', null, v.type) : t(v.type), v.titre ? h('bdi', null, ' · ' + v.titre) : '', ' · ', ltr(v.date), h('span', { 'class': 'aide' }, ' ' + v.saisies + ' ' + t('saisies')));
          }), evals.length ? null : h('p', { 'class': 'aide' }, t('vide')),
            h('div', { 'class': 'ligne' }, h('a', { 'class': 'bouton', href: '#/notes/a_' + NS.classe + '_' + NS.periode + '_' + m.id }, t('appreciations'))),
            c.bareme ? h('details', null, h('summary', null, t('nouvelle_evaluation')), formEvaluation(ctx, { matiere_id: m.id })) : null));
        });
        if (c.principal || bureau()) corps.append(h('p', null, h('a', { 'class': 'bouton', href: '#/notes/a_' + NS.classe + '_' + NS.periode + '_0' }, t('appreciation_generale'))));
        if (r.moyennes.length) corps.append(carte(t('moyennes'), table([t('nom'), t('moyenne_generale'), ''], r.moyennes.map(function (x) {
          return [h('bdi', null, nomEleve(x)), nombre(x.generale), h('a', { href: '#/bulletins/' + x.eleve_id + '_' + NS.periode }, t('bulletin'))];
        }))));
      });
    }
    z.append(choisirClasse(ctx, function () { dessiner().catch(function () {}); }), corps);
    if (est('direction')) reglagesNotes(z, ctx);
    return dessiner();
  });
};
function formEvaluation(ctx, v) {
  return formulaire('pile', function (d) {
    return api('evaluationEnregistrer', Object.assign({ id: v.id || '', classe_id: NS.classe, periode_id: NS.periode, matiere_id: v.matiere_id }, d)).then(function (r) { FLASH = { cle: 'fait' }; if (v.id) return rendre(); aller('#/notes/e_' + r.id); });
  }, choix('type_eval', 'type_id', ctx.types.map(function (x) { return [x.id, x.nom + ' (×' + x.poids + ')']; }), v.type_id || (ctx.types[0] || {}).id, true),
    champ('titre', 'titre', { maxlength: 80, value: v.titre || '' }), champ('date', 'date', { type: 'date', required: true, value: v.date || new Date().toISOString().slice(0, 10) }), valider(v.id ? 'enregistrer' : 'ajouter'));
}
function vueEvaluation(id, z) {
  return Promise.all([api('evaluation', { id: id }), api('notesContexte')]).then(function (x) {
    var r = x[0], v = r.evaluation, champs = {};
    NS = { classe: String(v.classe_id), periode: String(v.periode_id) };
    z.append(h('h1', null, h('bdi', null, r.classe + ' · ' + matiereDe(v))), h('p', null, h('bdi', null, v.type + (v.titre ? ' · ' + v.titre : '')), ' · ', ltr(v.date), ' · ', t('sur') + ' ', ltr(r.bareme), ' · ', h('a', { href: '#/notes' }, t('retour'))));
    var lignes = r.eleves.map(function (e) {
      var note = h('input', { inputmode: 'decimal', dir: 'ltr', size: 5, maxlength: 6, value: e.note === null ? '' : String(e.note), disabled: !r.modifiable, 'aria-label': t('note') + ' ' + nomEleve(e) });
      var abs = h('select', { disabled: !r.modifiable, 'aria-label': t('absence') + ' ' + nomEleve(e), onchange: function () { note.disabled = abs.value !== 'non'; if (note.disabled) note.value = ''; } },
        [['non', '—'], ['justifie', t('abs_justifiee')], ['non_justifie', t('abs_non_justifiee')]].map(function (o) { return h('option', { value: o[0], selected: e.absent === o[0] }, o[1]); }));
      if (e.absent !== 'non') note.disabled = true;
      champs[e.id] = [note, abs];
      return h('div', { 'class': 'saisie-note' }, h('strong', null, h('bdi', null, nomEleve(e))), note, abs);
    });
    z.append(r.modifiable ? formulaire('pile', function () {
      return api('notesSaisir', { id: v.id, notes: r.eleves.map(function (e) { return { id: e.id, note: champs[e.id][0].value, absent: champs[e.id][1].value }; }) }).then(function () { FLASH = { cle: 'fait' }; return rendre(); });
    }, carte(null, h('p', { 'class': 'aide' }, t('note_vide_aide')), lignes), valider('enregistrer')) : carte(null, h('p', { 'class': 'aide' }, t('err_notes_closes')), lignes));
    if (r.modifiable) z.append(h('details', { 'class': 'carte' }, h('summary', null, t('modifier')), formEvaluation(x[1], v),
      bouton('supprimer', function () { if (confirm(t('confirmer_suppr'))) api('evaluationSupprimer', { id: v.id }).then(function () { FLASH = { cle: 'fait' }; aller('#/notes'); }).catch(function () {}); })));
  });
}
function vueAppreciations(p, z) {
  var q = { classe_id: p[1], periode_id: p[2], matiere_id: p[3] };
  return api('appreciations', q).then(function (r) {
    var champs = {};
    z.append(h('h1', null, t(p[3] === '0' ? 'appreciation_generale' : 'appreciations')), h('p', null, h('bdi', null, r.classe + ' · ' + r.periode), ' · ', h('a', { href: '#/notes' }, t('retour'))));
    var lignes = r.eleves.map(function (e) {
      champs[e.id] = h('textarea', { rows: 2, maxlength: 300, disabled: !r.modifiable, 'aria-label': nomEleve(e) }, e.texte);
      return h('label', null, h('strong', null, h('bdi', null, nomEleve(e))), champs[e.id]);
    });
    z.append(r.modifiable ? formulaire('pile', function () {
      return api('appreciationsEnregistrer', Object.assign({ textes: r.eleves.map(function (e) { return { id: e.id, texte: champs[e.id].value }; }) }, q)).then(function () { FLASH = { cle: 'fait' }; return rendre(); });
    }, carte(null, lignes), valider('enregistrer')) : carte(null, lignes));
  });
}
function reglagesNotes(z, ctx) {
  var r = ctx.reglages;
  function num(k) { return champ(k, k, { type: 'number', min: 0, max: 100, value: r[k], required: true }); }
  z.append(h('details', { 'class': 'carte sans-impression' }, h('summary', null, t('reglages_notes')), formulaire('pile', function (d) {
    return api('notesRegler', d).then(function () { FLASH = { cle: 'fait' }; return rendre(); });
  }, h('p', { 'class': 'aide' }, t('bareme_aide')), num('bareme_maternelle'), num('bareme_primaire'), num('bareme_moyen'), num('bareme_secondaire'),
    choix('non_justifiee', 'non_justifiee', [['exclue', t('abs_exclue')], ['zero', t('abs_zero')]], r.non_justifiee, true), coche('rang_bulletin', 'rang', r.rang),
    h('p', { 'class': 'aide' }, t('mentions_aide')), num('felicitations'), num('tableau'), num('encouragements'), valider('enregistrer'))));
  return liste('annees').then(function (annees) {
    var c = { annees: annees, periodes: ctx.periodes, types_eval: ctx.types };
    z.append(h('details', { 'class': 'sans-impression' }, h('summary', null, t('periodes_types')), bloc('periodes', c, true), bloc('types_eval', c, true)));
  }).catch(function () {});
}

/* ----- bulletins ----- */
V.bulletins = function (arg, z) {
  if (arg) return vueBulletin(arg.split('_'), z);
  if (!bureau()) return api('bulletins').then(function (r) {
    z.append(h('h1', null, t('bulletins')), carte(null, r.bulletins.length ? r.bulletins.map(function (b) {
      return h('a', { 'class': 'bouton seance', href: '#/bulletins/' + b.eleve_id + '_' + b.periode_id }, h('bdi', null, nomEleve(b)), ' · ', h('bdi', null, b.periode), ' · ', ltr(b.publie_le.slice(0, 10)));
    }) : h('p', { 'class': 'aide' }, t('aucun_bulletin'))));
  });
  return api('notesContexte').then(function (ctx) {
    var corps = h('div', null);
    function dessiner() {
      return api('notesClasse', { classe_id: NS.classe, periode_id: NS.periode }).then(function (r) {
        corps.textContent = '';
        corps.append(carte(null, h('p', null, t('etat') + ' : ', t('n_' + r.etat)), r.moyennes.length ? table([t('nom'), t('moyenne_generale')], r.moyennes.map(function (x) {
          return [h('a', { href: '#/bulletins/' + x.eleve_id + '_' + NS.periode }, h('bdi', null, nomEleve(x))), nombre(x.generale)];
        })) : h('p', { 'class': 'aide' }, t('vide'))));
      });
    }
    z.append(h('h1', null, t('bulletins')));
    if (!ctx.classes.length || !ctx.periodes.length) { z.append(carte(null, h('p', { 'class': 'aide' }, t('notes_vide')))); return; }
    z.append(choisirClasse(ctx, function () { dessiner().catch(function () {}); }), corps);
    return dessiner();
  });
};
var LANGUE_BULLETIN = '';
function vueBulletin(p, z) {
  return api('bulletin', { eleve_id: p[0], periode_id: p[1] }).then(function (r) {
    var b = r.bulletin, feuille = h('div', { 'class': 'carte bulletin' });
    var lang = LANGUE_BULLETIN || (L === 'ar' ? 'ar' : 'fr');
    var sel = h('select', { 'aria-label': t('langue_bulletin'), onchange: function () { LANGUE_BULLETIN = sel.value; dessiner(sel.value); } }, [['fr', 'Français'], ['ar', 'العربية'], ['bi', 'Français / العربية'], ['en', 'English']].map(function (o) { return h('option', { value: o[0], selected: o[0] === lang }, o[1]); }));
    function dessiner(choisie) {
      var idx = { fr: 0, en: 1, ar: 2 };
      function tl(k) { var v = TEXTES[k]; return !v ? k : choisie === 'bi' ? v[0] + ' / ' + v[2] : v[idx[choisie]]; }
      function nom(fr, ar) { return choisie === 'ar' ? ar || fr : choisie === 'bi' && ar ? fr + ' / ' + ar : fr; }
      var e = b.eleve, prenomNom = nom(e.nom + ' ' + e.prenom, e.nom_ar ? e.nom_ar + ' ' + (e.prenom_ar || '') : '');
      feuille.textContent = ''; feuille.setAttribute('dir', choisie === 'ar' ? 'rtl' : 'ltr'); feuille.setAttribute('lang', choisie === 'ar' ? 'ar' : choisie === 'en' ? 'en' : 'fr');
      var blocs = [h('h2', null, h('bdi', null, b.ecole)), h('p', null, h('strong', null, tl('bulletin')), ' · ', h('bdi', null, b.periode), ' · ', ltr(b.annee)),
        h('p', null, h('bdi', null, prenomNom), ' · ', h('bdi', null, b.classe), ' · ', ltr(e.matricule)),
        b.bareme ? table([tl('matiere'), tl('coefficient'), tl('moyenne') + ' / ' + b.bareme, tl('appreciation')], b.matieres.map(function (m) { return [h('bdi', null, nom(m.nom, m.nom_ar)), ltr(m.coefficient), nombre(m.moyenne), h('bdi', null, m.appreciation)]; }))
          : table([tl('matiere'), tl('appreciation')], b.matieres.map(function (m) { return [h('bdi', null, nom(m.nom, m.nom_ar)), h('bdi', null, m.appreciation)]; })),
        b.bareme ? h('p', { 'class': 'generale' }, tl('moyenne_generale') + ' : ', nombre(b.generale), b.mention ? ' · ' + tl('m_' + b.mention) : '', b.rang ? h('span', null, ' · ' + tl('rang') + ' : ', ltr(b.rang + ' / ' + b.effectif)) : null) : null,
        b.appreciation ? h('p', null, tl('appreciation_generale') + ' : ', h('bdi', null, b.appreciation)) : null,
        h('p', null, tl('abs_justifiees') + ' : ', ltr(b.absences.justifiees), ' · ' + tl('abs_non_justifiees') + ' : ', ltr(b.absences.non_justifiees), ' · ' + tl('retards') + ' : ', ltr(b.absences.retards)),
        h('p', { 'class': 'aide' }, tl('edite_le') + ' ', ltr(b.date), r.publie ? '' : ' · ' + tl('provisoire'))];
      blocs.forEach(function (x) { if (x) feuille.append(x); });
    }
    z.append(h('h1', { 'class': 'sans-impression' }, t('bulletin')), h('div', { 'class': 'ligne sans-impression' }, h('a', { href: '#/bulletins' }, t('retour')), sel, imprimer()), feuille);
    dessiner(lang);
  });
}
