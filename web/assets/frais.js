'use strict';
/* Frais, comptes des élèves, reçus et impayés. Les montants arrivent en centimes. */
function argent(c, monnaie) { return ltr((Number(c) / 100).toFixed(2) + ' ' + monnaie); }
function gestionnaire() { return est('direction') || est('comptable'); }
function caisse() { return gestionnaire() || est('secretariat'); }
function aujourd() { var d = new Date(); return new Date(d - d.getTimezoneOffset() * 60000).toISOString().slice(0, 10); }
function numeroRecu(r) { return r.exercice + '-' + ('0000' + r.numero).slice(-5); }

V.frais = function (arg, z) {
  if (arg) return vueCompte(arg, z);
  if (!caisse()) return api('eleves').then(function (r) {
    z.append(h('h1', null, t('frais')), carte(null, r.eleves.length ? r.eleves.map(function (e) { return h('a', { 'class': 'bouton seance', href: '#/frais/' + e.id }, h('bdi', null, nomEleve(e))); }) : h('p', { 'class': 'aide' }, t('vide'))));
  });
  return Promise.all([api('fraisContexte'), api('impayes'), api('eleves')]).then(function (x) {
    var ctx = x[0], imp = x[1], eleves = x[2].eleves, m = ctx.monnaie;
    var rech = h('input', { type: 'search', placeholder: t('rechercher'), 'aria-label': t('rechercher') }), res = h('div', { 'class': 'seances' });
    rech.addEventListener('input', function () {
      var q = rech.value.trim().toLowerCase(); res.textContent = '';
      if (q.length < 2) return;
      eleves.filter(function (e) { return [e.nom, e.prenom, e.nom_ar, e.prenom_ar, e.matricule].join(' ').toLowerCase().indexOf(q) >= 0; }).slice(0, 10).forEach(function (e) { res.append(h('a', { 'class': 'bouton', href: '#/frais/' + e.id }, h('bdi', null, nomEleve(e)), ' · ', ltr(e.matricule))); });
    });
    z.append(h('h1', null, t('frais')), carte(t('compte_eleve'), rech, res));
    z.append(carte(t('impayes'), imp.impayes.length ? imp.impayes.map(function (i) {
      var texte = t('msg_impaye').replace('{eleve}', nomEleve(i)).replace('{montant}', (i.du / 100).toFixed(2) + ' ' + m).replace('{date}', i.depuis).replace('{ecole}', ME.ecole);
      return h('div', { 'class': 'personne' }, h('a', { href: '#/frais/' + i.eleve_id }, h('bdi', null, nomEleve(i))), ' · ', argent(i.du, m), ' · ' + t('depuis') + ' ', ltr(i.depuis), liensMessage(i.responsable, texte));
    }) : h('p', { 'class': 'aide' }, t('aucun_impaye'))));
    if (gestionnaire()) blocTarifs(z, ctx);
    if (est('direction')) z.append(h('details', { 'class': 'carte' }, h('summary', null, t('monnaie')), formulaire('pile', function (d) {
      return api('fraisRegler', d).then(function () { FLASH = { cle: 'fait' }; return rendre(); });
    }, champ('monnaie', 'monnaie', { value: m, maxlength: 8, required: true }), valider('enregistrer'))));
  });
};
function blocTarifs(z, ctx) {
  var m = ctx.monnaie;
  var appliquer = formulaire('pile', function (d) {
    var c = d.cible_id.split(':');
    return api('echeancierGenerer', { frais_id: d.frais_id, cible: c[0], id: c[1], premiere: d.premiere }).then(function (r) { FLASH = { cle: r.eleves ? 'echeancier_cree' : 'echeancier_deja' }; return rendre(); });
  }, choix('tarif', 'frais_id', ctx.frais.map(function (f) { return [f.id, f.libelle]; }), null, true),
    choix('appliquer_a', 'cible_id', ctx.niveaux.map(function (n) { return ['niveau:' + n.id, t('niveau') + ' ' + n.nom]; }).concat(ctx.classes.map(function (c) { return ['classe:' + c.id, t('classe') + ' ' + c.nom]; })), null, true),
    champ('premiere_echeance', 'premiere', { type: 'date', required: true }), valider('creer_echeances'));
  z.append(carte(t('tarifs'), ctx.frais.length ? table([t('nom'), t('montant'), t('nb_echeances'), ''], ctx.frais.map(function (f) {
    return [h('span', null, h('bdi', null, f.libelle), ' · ' + t('c_' + f.categorie)), argent(f.montant, m), ltr(f.echeances), bouton('supprimer', function () { if (confirm(t('confirmer_suppr'))) api('fraisSupprimer', { id: f.id }).then(function () { FLASH = { cle: 'fait' }; rendre(); }).catch(function () {}); })];
  })) : h('p', { 'class': 'aide' }, t('tarifs_aide')),
    h('details', null, h('summary', null, t('ajouter')), formulaire('pile', function (d) {
      return api('fraisEnregistrer', d).then(function () { FLASH = { cle: 'fait' }; return rendre(); });
    }, champ('nom', 'libelle', { required: true, maxlength: 80 }), choix('categorie', 'categorie', ['inscription', 'scolarite', 'transport', 'cantine', 'autre'].map(function (c) { return [c, t('c_' + c)]; }), 'scolarite', true),
      champ('montant_par_echeance', 'montant', { inputmode: 'decimal', dir: 'ltr', required: true }), champ('nb_echeances', 'echeances', { type: 'number', min: 1, max: 12, value: 1, required: true }), champ('intervalle_mois', 'intervalle', { type: 'number', min: 1, max: 12, value: 1, required: true }), valider('ajouter'))),
    ctx.frais.length ? h('details', null, h('summary', null, t('creer_echeances')), appliquer) : null));
}
function vueCompte(id, z) {
  return api('compteEleve', { eleve_id: id }).then(function (r) {
    var m = r.monnaie, e = r.eleve;
    z.append(h('h1', null, h('bdi', null, nomEleve(e))), h('p', null, ltr(e.matricule), ' · ', h('a', { href: '#/frais' }, t('retour'))));
    z.append(carte(t('reste_a_payer'), h('p', { 'class': 'chiffre' }, argent(r.solde, m))));
    z.append(carte(t('echeances'), r.echeances.length ? r.echeances.map(function (d) {
      var reste = d.montant - d.remise - d.paye;
      return h('div', { 'class': 'personne' }, h('strong', null, h('bdi', null, d.libelle)), ' · ', ltr(d.date_due),
        h('p', null, argent(d.montant, m), d.remise ? h('span', null, ' · ' + t('remise') + ' ', argent(d.remise, m), ' (', h('bdi', null, d.motif), ')') : null, ' · ' + t('paye') + ' ', argent(d.paye, m), ' · ' + t('reste') + ' ', argent(reste, m)),
        est('direction') ? h('details', null, h('summary', null, t('remise')), formulaire('ligne', function (f) { return api('remise', { id: d.id, remise: f.remise, motif: f.motif }).then(function () { FLASH = { cle: 'fait' }; return rendre(); }); },
          h('input', { name: 'remise', inputmode: 'decimal', dir: 'ltr', value: (d.remise / 100).toFixed(2), 'aria-label': t('remise'), size: 8 }), h('input', { name: 'motif', value: d.motif || '', maxlength: 200, 'aria-label': t('motif_remise'), placeholder: t('motif_remise') }), valider('enregistrer'))) : null,
        gestionnaire() && !d.paye ? bouton('supprimer', function () { if (confirm(t('confirmer_suppr'))) api('echeanceSupprimer', { id: d.id }).then(function () { FLASH = { cle: 'fait' }; rendre(); }).catch(function () {}); }) : null);
    }) : h('p', { 'class': 'aide' }, t('vide'))));
    if (caisse() && r.solde > 0) z.append(carte(t('encaisser'), formulaire('pile', function (d) {
      if (!confirm(t('encaisser_confirmer') + ' ' + d.montant + ' ' + m)) return;
      return api('encaisser', Object.assign({ eleve_id: e.id }, d)).then(function (x) { FLASH = { cle: 'encaisse' }; aller('#/recu/' + x.id); });
    }, champ('montant', 'montant', { inputmode: 'decimal', dir: 'ltr', required: true }), choix('mode', 'mode', ['especes', 'cheque', 'virement'].map(function (x) { return [x, t(x)]; }), 'especes', true),
      champ('reference', 'reference', { maxlength: 60 }), champ('date', 'date', { type: 'date', value: aujourd(), max: aujourd(), required: true }), valider('encaisser'))));
    z.append(carte(t('recus'), r.recus.length ? r.recus.map(function (x) {
      return h('a', { 'class': 'bouton seance', href: '#/recu/' + x.id }, ltr(numeroRecu(x)), ' · ', ltr(x.date), ' · ', argent(x.montant, m), Number(x.annule) ? ' · ' + t('annule') : '');
    }) : h('p', { 'class': 'aide' }, t('vide'))));
  });
}
V.recu = function (id, z) {
  return api('recu', { id: id }).then(function (x) {
    var r = x.recu, d = r.donnees, m = d.monnaie, e = d.eleve;
    var feuille = h('div', { 'class': 'carte bulletin' });
    [h('h2', null, h('bdi', null, d.ecole)), h('p', null, h('strong', null, t('recu') + ' '), ltr(numeroRecu(r)), ' · ', ltr(r.date)),
      r.annule_le ? h('p', { 'class': 'consigne' }, t('annule') + ' · ', h('bdi', null, r.annule_motif)) : null,
      h('p', null, h('bdi', null, nomEleve(e)), ' · ', ltr(e.matricule)),
      table([t('echeances'), t('montant')], d.lignes.map(function (l) { return [h('bdi', null, l.libelle), argent(l.montant, m)]; })),
      h('p', { 'class': 'generale' }, t('total') + ' : ', argent(r.montant, m)), h('p', null, t(r.mode), r.reference ? h('bdi', null, ' · ' + r.reference) : '')].forEach(function (n) { if (n) feuille.append(n); });
    z.append(h('div', { 'class': 'ligne sans-impression' }, h('a', { href: r.eleve_id ? '#/frais/' + r.eleve_id : '#/frais' }, t('retour')), imprimer()), feuille);
    if (gestionnaire() && !r.annule_le) z.append(h('details', { 'class': 'carte sans-impression' }, h('summary', null, t('annuler_recu')), formulaire('pile', function (f) {
      if (!confirm(t('annuler_recu_confirmer'))) return;
      return api('recuAnnuler', { id: r.id, motif: f.motif }).then(function () { FLASH = { cle: 'fait' }; return rendre(); });
    }, champ('motif_annulation', 'motif', { required: true, maxlength: 200 }), valider('annuler_recu'))));
  });
};
