'use strict';
/* Annonces, accueil des parents et statistiques. */
V.annonces = function (arg, z) {
  return api('annonces').then(function (r) {
    z.append(h('h1', null, t('annonces')));
    if (r.cibles.length) z.append(h('details', { 'class': 'carte' }, h('summary', null, t('nouvelle_annonce')), formulaire('pile', function (d) {
      var c = d.destinataires.split(':');
      return api('annoncePublier', { cible: c[0], cible_id: c[1], titre: d.titre, texte: d.texte }).then(function () { FLASH = { cle: 'annonce_publiee' }; return rendre(); });
    }, choix('destinataires', 'destinataires', r.cibles.map(function (c) { return [c.cible + ':' + c.id, c.cible === 'ecole' ? t('toute_ecole') : t(c.cible === 'classe' ? 'classe' : 'niveau') + ' ' + c.nom]; }), null, true),
      champ('titre_annonce', 'titre', { required: true, maxlength: 120 }), h('label', null, t('texte'), h('textarea', { name: 'texte', rows: 5, maxlength: 2000, required: true })), h('p', { 'class': 'aide' }, t('annonce_aide')), valider('publier_annonce'))));
    if (!r.annonces.length) z.append(carte(null, h('p', { 'class': 'aide' }, t('vide'))));
    r.annonces.forEach(function (a) {
      z.append(carte(null, h('h2', null, a.nouveau ? h('span', { 'class': 'pastille' }, t('nouveau_')) : null, ' ', h('bdi', null, a.titre)),
        h('p', { 'class': 'aide' }, ltr(a.publie_le.slice(0, 10)), ' · ', a.cible === 'ecole' ? t('toute_ecole') : h('bdi', null, a.classe || a.niveau || ''), ' · ', h('bdi', null, a.auteur || '')),
        h('p', { 'class': 'texte-annonce', dir: 'auto' }, a.texte),
        a.lectures ? h('p', { 'class': 'aide' }, t('lue_par') + ' ', ltr(a.lectures.lus + ' / ' + a.lectures.total), ' ' + t('parents_vises')) : null,
        a.retirable ? h('div', { 'class': 'ligne' }, h('a', { 'class': 'bouton', target: '_blank', rel: 'noopener', href: 'https://wa.me/?text=' + encodeURIComponent(a.titre + '\n' + a.texte + '\n' + ME.ecole) }, 'WhatsApp'),
          bouton('retirer', function () { if (confirm(t('confirmer_suppr'))) api('annonceRetirer', { id: a.id }).then(function () { FLASH = { cle: 'fait' }; rendre(); }).catch(function () {}); })) : null));
    });
  });
};

function accueilParent(z) {
  return api('suivi').then(function (r) {
    if (r.non_lues) z.append(h('p', { 'class': 'demo' }, h('a', { href: '#/annonces' }, t('annonces_non_lues') + ' : ' + r.non_lues)));
    if (!r.enfants.length) z.append(carte(null, h('p', { 'class': 'aide' }, t('aucun_enfant'))));
    r.enfants.forEach(function (e) {
      z.append(carte(null, h('h2', null, h('bdi', null, nomEleve(e)), e.classe ? h('span', { 'class': 'aide' }, ' · ' + e.classe) : null),
        h('p', null, t('abs_non_justifiees') + ' : ', ltr(e.absences)), h('p', null, t('echu_a_payer') + ' : ', argent(e.du, r.monnaie)), h('p', null, t('bulletins') + ' : ', ltr(e.bulletins)),
        h('div', { 'class': 'ligne' }, h('a', { 'class': 'bouton', href: '#/eleve/' + e.id }, t('dossier')), h('a', { 'class': 'bouton', href: '#/frais/' + e.id }, t('frais')), h('a', { 'class': 'bouton', href: '#/bulletins' }, t('bulletins')), h('a', { 'class': 'bouton', href: '#/emploi' }, t('emploi')))));
    });
  });
}

var STAT_PERIODE = '';
V.statistiques = function (arg, z) {
  function barre(pct) { var b = h('span', { 'class': 'barre' }, h('i', null)); b.firstChild.style.width = Math.max(0, Math.min(100, pct)) + '%'; return b; }
  return api('statistiques', { periode_id: STAT_PERIODE }).then(function (r) {
    z.append(h('h1', null, t('statistiques')));
    if (r.classes) {
      z.append(carte(t('effectifs_presences'), r.classes.length ? table([t('classe'), t('effectif'), t('taux_absence'), t('taux_retard')], r.classes.map(function (c) {
        return [h('bdi', null, c.nom), h('span', null, ltr(c.effectif + (c.capacite ? ' / ' + c.capacite : '')), c.capacite ? barre(100 * c.effectif / c.capacite) : null), c.absences === null ? '—' : ltr(c.absences + ' %'), c.retards === null ? '—' : ltr(c.retards + ' %')];
      })) : h('p', { 'class': 'aide' }, t('vide'))));
      var sel = h('select', { 'aria-label': t('periode'), onchange: function () { STAT_PERIODE = sel.value; rendre(); } }, r.periodes.map(function (p) { return h('option', { value: p.id, selected: Number(p.id) === r.periode }, p.nom); }));
      z.append(carte(t('moyennes'), r.periodes.length ? sel : null, r.moyennes.length ? r.moyennes.map(function (c) {
        return h('div', { 'class': 'personne' }, h('strong', null, h('bdi', null, c.classe)), ' · ' + t('moyenne_generale') + ' : ', nombre(c.generale),
          table([t('matiere'), t('moyenne')], c.matieres.map(function (m) { return [h('bdi', null, m.nom), h('span', null, nombre(m.moyenne), c.bareme ? barre(100 * m.moyenne / c.bareme) : null)]; })));
      }) : h('p', { 'class': 'aide' }, t('vide'))));
    }
    if (r.encaissements) z.append(carte(t('encaissements'), h('p', null, t('impayes') + ' : ', argent(r.impayes.total, r.monnaie), ' · ', ltr(r.impayes.eleves), ' ' + t('eleves_concernes')),
      r.encaissements.length ? table([t('mois'), t('montant'), t('recus')], r.encaissements.map(function (m) { return [ltr(m.mois), argent(m.total, r.monnaie), ltr(m.recus)]; })) : h('p', { 'class': 'aide' }, t('vide'))));
  });
};
