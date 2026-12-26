'use strict';
/* Nibras : interface. Le texte des données est toujours posé par textContent (jamais innerHTML). */
var VERSION = '2026.12.26.7';
var L = 'fr', ME = null, CSRF = '', FLASH = null, RENDU = 0;
var $ = function (s) { return document.querySelector(s); };
function t(k) { var x = TEXTES[k]; return x ? x[{ fr: 0, en: 1, ar: 2 }[L]] : k; }

function h(tag, attrs) {
  var e = document.createElement(tag), i, k;
  for (k in attrs || {}) {
    if (k.indexOf('on') === 0) e.addEventListener(k.slice(2), attrs[k]);
    else if (attrs[k] !== false && attrs[k] !== null && attrs[k] !== undefined) e.setAttribute(k, attrs[k] === true ? '' : attrs[k]);
  }
  for (i = 2; i < arguments.length; i++) [].concat(arguments[i]).forEach(function (c) { if (c !== null && c !== undefined && c !== false) e.append(c); });
  return e;
}
function ltr(x) { return h('bdi', { dir: 'ltr' }, String(x)); }
function carte(titre) { var c = h('section', { 'class': 'carte' }, titre ? h('h2', null, titre) : null); for (var i = 1; i < arguments.length; i++) if (arguments[i]) [].concat(arguments[i]).forEach(function (x) { c.append(x); }); return c; }
function table(entetes, lignes) {
  return h('div', { 'class': 'defil' }, h('table', null, h('thead', null, h('tr', null, entetes.map(function (x) { return h('th', null, x); }))),
    h('tbody', null, lignes.map(function (l) { return h('tr', null, l.map(function (c) { return h('td', null, c); })); }))));
}
function bouton(cle, fn, principal) { return h('button', { type: 'button', 'class': principal ? 'p' : '', onclick: fn }, t(cle)); }
function champ(cle, nom, attrs) { var i = h('input', Object.assign({ name: nom }, attrs || {})); return h('label', null, t(cle), i); }
function dire(cle, mauvais) { FLASH = { cle: cle, mauvais: !!mauvais }; var z = $('#flash'); if (z) { z.textContent = t(cle); z.className = mauvais ? 'bad' : 'ok'; z.hidden = false; } }

var PRET = null;
function api(action, donnees) {
  // Aucun appel ne part avant d'avoir reçu le jeton de la session.
  if (action !== 'moi' && !CSRF) {
    PRET = PRET || api('moi').then(function (r) { CSRF = r.csrf; PRET = null; });
    return PRET.then(function () { return api(action, donnees); });
  }
  return fetch('api.php', { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', 'X-CSRF': CSRF }, body: JSON.stringify(Object.assign({ action: action }, donnees || {})) })
    .then(function (r) { return r.json(); }, function () { return { ok: false, err: 'reseau' }; })
    .catch(function () { return { ok: false, err: 'serveur' }; })
    .then(function (r) {
      if (r.ok) return r;
      var cle = 'err_' + r.err; if (!TEXTES[cle]) cle = String(r.err).indexOf('sauv_') === 0 ? 'err_sauv' : 'err_serveur';
      if (r.err === 'session' && ME) { ME = null; return charger().then(function () { dire(cle, true); throw r; }); }
      dire(cle, true); throw r;
    });
}
/* Envoi d'un formulaire : bouton bloqué pendant l'appel. */
function formulaire(classe, fn) {
  var f = h('form', { 'class': classe, onsubmit: function (ev) {
    ev.preventDefault(); var b = f.querySelector('button[type=submit]'); b.disabled = true;
    var d = {}; new FormData(f).forEach(function (v, k) { if (k === 'roles' || k === 'jours') (d[k] = d[k] || []).push(v); else d[k] = v; });
    Promise.resolve(fn(d, f)).catch(function () {}).then(function () { b.disabled = false; });
  } });
  for (var i = 2; i < arguments.length; i++) [].concat(arguments[i]).forEach(function (x) { f.append(x); });
  return f;
}
function valider(cle) { return h('button', { type: 'submit', 'class': 'p' }, t(cle)); }
function montrerLien(lien) {
  var z = $('#lien'); z.textContent = ''; z.hidden = false;
  z.append(h('p', null, t('lien_a_donner')), h('input', { readonly: true, dir: 'ltr', value: lien, 'aria-label': t('lien_a_donner') }),
    bouton('copier', function () { navigator.clipboard.writeText(lien).then(function () { dire('copie'); }); }));
}
function aller(route) { if (location.hash === route) rendre(); else location.hash = route; }

/* ----- vues publiques ----- */
var V = {};
V.connexion = function () {
  var code = champ('code', 'code', { required: true, autocomplete: 'organization', dir: 'ltr', maxlength: 20 }), info = h('p', { 'class': 'aide', role: 'status' });
  var f = formulaire('pile', function (d) {
    return api('connexion', d).then(function (r) { ME = r.utilisateur; CSRF = r.csrf; FLASH = null; aller('#/'); });
  }, code, champ('identifiant', 'identifiant', { required: true, autocomplete: 'username', dir: 'ltr' }), champ('mdp', 'mot_de_passe', { required: true, type: 'password', autocomplete: 'current-password' }), info, valider('connecter'));
  MultisiteDetection.lier(code.querySelector('input'), function (x) { return api('detecter', { texte: x }).then(function (r) { return r.ecole; }); }, function (e) { info.textContent = t('detectee') + ' ' + e.nom; });
  return h('div', { 'class': 'entree' }, carte(null, h('img', { src: 'icons/logo.png', alt: 'Nibras', width: 131, height: 160 }), f,
    h('p', null, h('a', { href: '#/oublie' }, t('oublie'))), h('p', null, h('a', { href: 'https://jawladev.com/#nibras/essai', rel: 'noopener' }, t('essai')))));
};
V.oublie = function () {
  return h('div', { 'class': 'entree' }, carte(t('oublie_titre'), formulaire('pile', function (d) { return api('oublie', d).then(function () { dire('oublie_fait'); }); },
    champ('code', 'code', { required: true, dir: 'ltr' }), champ('identifiant', 'identifiant', { required: true, dir: 'ltr' }), valider('envoyer')), h('p', null, h('a', { href: '#/' }, t('retour')))));
};
function doubleMdp(d, fn) { if (d.mot_de_passe !== d.confirmation) { dire('mdp_differents', true); return null; } return fn(); }
V.motdepasse = function (jeton) {
  return h('div', { 'class': 'entree' }, carte(t('choisir_mdp'), formulaire('pile', function (d) {
    return doubleMdp(d, function () {
      return api('motdepasse', { jeton: jeton, mot_de_passe: d.mot_de_passe }).then(function (r) {
        aller('#/'); FLASH = { cle: 'mdp_change' }; setTimeout(function () { var c = $('input[name=code]'), i = $('input[name=identifiant]'); if (c) { c.value = r.code; i.value = r.identifiant; } }, 50);
      });
    });
  }, champ('nouveau_mdp', 'mot_de_passe', { type: 'password', required: true, minlength: 10, autocomplete: 'new-password' }), champ('confirmer_mdp', 'confirmation', { type: 'password', required: true, autocomplete: 'new-password' }), valider('enregistrer'))));
};
V.aide = function (id) {
  var z = h('div', null);
  fetch('naim-kb.json', { cache: 'no-cache' }).then(function (r) { return r.json(); }).then(function (kb) {
    kb.passages.filter(function (p) { return p.langue === L; }).forEach(function (p) { z.append(h('section', { 'class': 'carte' + (p.id === id ? ' vise' : ''), id: p.id }, h('h2', null, p.titre), h('p', null, p.texte))); });
    var v = id && document.getElementById(id); if (v) v.scrollIntoView();
  });
  return h('div', null, h('h1', null, t('aide')), z);
};
V.nouveautes = function () {
  var z = h('div', null);
  fetch('nouveautes.json', { cache: 'no-cache' }).then(function (r) { return r.json(); }).then(function (n) {
    n.versions.forEach(function (v) { z.append(carte(null, h('h2', null, ltr(v.version)), h('ul', null, v[L].map(function (x) { return h('li', null, x); })))); });
  });
  return h('div', null, h('h1', null, t('nouveautes')), z);
};
V.confidentialite = function () { return h('div', null, h('h1', null, t('confidentialite')), carte(null, h('p', null, t('conf_1')), h('p', null, t('conf_2')), h('p', null, t('conf_3')))); };

/* ----- vues connectées ----- */
V.accueil = function (arg, z) {
  z.append(h('h1', null, t('bienvenue') + ' ', h('bdi', null, ME.nom)), carte(ME.ecole, h('p', null, ME.roles.map(t).join(' · ') || t('editeur'))));
  if (ME.editeur) return Promise.resolve();
  return bureau() ? tableauDeBord(z) : est('enseignant') ? maJournee(z) : est('parent') ? accueilParent(z) : Promise.resolve();
};
function cases(choisis) {
  return h('fieldset', null, h('legend', null, t('roles')), ['direction', 'secretariat', 'enseignant', 'comptable', 'parent'].map(function (r) {
    return h('label', { 'class': 'case' }, h('input', { type: 'checkbox', name: 'roles', value: r, checked: choisis.indexOf(r) >= 0 }), t(r));
  }));
}
V.comptes = function (id, z) {
  return api('comptes').then(function (r) {
    var edition = h('div', null);
    z.append(h('h1', null, t('comptes')), h('div', { id: 'lien', 'class': 'carte', hidden: true }), carte(null, table([t('nom'), t('identifiant'), t('roles'), t('actif'), ''], r.comptes.map(function (c) {
      return [h('bdi', null, c.nom), ltr(c.identifiant), c.roles.map(t).join(' · '), !c.actif ? t('inactif') : c.active_mdp ? t('actif') : t('invite'), h('div', { 'class': 'ligne' },
        bouton('modifier', function () {
          edition.textContent = '';
          edition.append(carte(c.nom, formulaire('pile', function (d) { return api('compteModifier', { id: c.id, roles: d.roles || [], actif: !!d.actif }).then(function () { FLASH = { cle: 'fait' }; rendre(); }); },
            cases(c.roles), h('label', { 'class': 'case' }, h('input', { type: 'checkbox', name: 'actif', checked: !!c.actif }), t('actif')), h('div', { 'class': 'ligne' }, valider('enregistrer'), bouton('annuler', function () { edition.textContent = ''; })))));
          edition.scrollIntoView();
        }), c.actif ? bouton('nouveau_lien', function () { api('compteLien', { id: c.id }).then(function (x) { montrerLien(x.lien); }).catch(function () {}); }) : null)];
    }))), edition, carte(t('nouveau_compte'), formulaire('pile', function (d, f) {
      return api('compteCreer', d).then(function (x) { f.reset(); FLASH = { cle: 'fait' }; return rendre().then(function () { montrerLien(x.lien); }); });
    }, champ('nom', 'nom', { required: true }), champ('identifiant', 'identifiant', { required: true, dir: 'ltr', autocomplete: 'off' }), champ('email', 'email', { type: 'email', dir: 'ltr' }), cases([]), valider('creer'))));
  });
};
V.reglages = function () {
  return h('div', null, h('h1', null, t('reglages')), carte(ME.ecole, h('p', null, t('code') + ' : ', ltr(ME.espace)), formulaire('pile', function (d) {
    return api('ecoleModifier', d).then(function () { return charger().then(function () { dire('fait'); }); });
  }, champ('nom_ecole', 'nom', { required: true, value: ME.ecole }), champ('email_ecole', 'email', { type: 'email', dir: 'ltr' }), valider('enregistrer'))));
};
function quand(x) { return ltr(String(x).replace('T', ' ').replace('Z', ' UTC').slice(0, 20)); }
V.journal = function (id, z) {
  return api('journal').then(function (r) {
    z.append(h('h1', null, t('journal')), carte(null, table([t('date'), t('personne'), t('action'), t('cible')], r.journal.map(function (j) { return [quand(j.le), h('bdi', null, j.nom || t('editeur')), t('j_' + j.action), ltr(j.cible || '')]; }))));
  });
};
V.sauvegardes = function (id, z) {
  return api('sauvegardes').then(function (r) {
    var zone = h('div', null);
    z.append(h('h1', null, t('sauvegardes')), h('p', null, h('button', { type: 'button', 'class': 'p', onclick: function (ev) {
      ev.target.disabled = true; api('sauvegarder').then(function () { FLASH = { cle: 'fait' }; rendre(); }).catch(function () { ev.target.disabled = false; });
    } }, t('sauvegarder'))), carte(null, r.sauvegardes.length ? table([t('date'), t('type'), t('taille'), ''], r.sauvegardes.map(function (s) {
      return [quand(s.date), t(s.type), ltr(Math.ceil(s.taille / 1024) + ' Ko'), h('div', { 'class': 'ligne' },
        bouton('telecharger', function () {
          api('sauvegardeFichier', { id: s.id }).then(function (x) {
            var bin = atob(x.fichier.base64), o = new Uint8Array(bin.length), i; for (i = 0; i < bin.length; i++) o[i] = bin.charCodeAt(i);
            var a = h('a', { href: URL.createObjectURL(new Blob([o])), download: x.fichier.nom }); document.body.append(a); a.click(); a.remove();
          }).catch(function () {});
        }),
        bouton('restaurer', function () {
          zone.textContent = '';
          zone.append(carte(t('restaurer'), h('p', null, t('restaurer_avert'), ' ', h('strong', null, h('bdi', null, ME.editeur ? 'ADMIN' : ME.ecole))), formulaire('pile', function (d) {
            return api('restaurer', { id: s.id, confirme: d.confirme }).then(function () { FLASH = { cle: 'restaure' }; return charger(); });
          }, h('input', { name: 'confirme', required: true, 'aria-label': t('restaurer') }), h('div', { 'class': 'ligne' }, valider('restaurer'), bouton('annuler', function () { zone.textContent = ''; })))));
          zone.scrollIntoView();
        }))];
    })) : h('p', null, t('aucune'))), zone);
  });
};
V.ecoles = function (id, z) {
  return api('ecoles').then(function (r) {
    function lic(e, action, plus) { return function () { api('ecoleLicence', Object.assign({ id: e.id, operation: action }, plus || {})).then(function () { FLASH = { cle: 'fait' }; rendre(); }).catch(function () {}); }; }
    z.append(h('h1', null, t('ecoles')), h('div', { id: 'lien', 'class': 'carte', hidden: true }), carte(null, table([t('ecole'), t('code'), t('licence'), t('fin'), t('utilisateurs'), ''], r.ecoles.map(function (e) {
      return [h('bdi', null, e.nom), ltr(e.code), t('etat_' + e.etat), e.fin ? ltr(e.fin) : '—', ltr(e.utilisateurs), h('div', { 'class': 'ligne' }, bouton('prolonger', lic(e, 'prolonger', { jours: 30 })),
        e.etat === 'suspendu' ? bouton('reactiver', lic(e, 'reactiver')) : bouton('suspendre', lic(e, 'suspendre')),
        bouton('lien_direction', function () { api('ecoleLien', { id: e.id }).then(function (x) { montrerLien(x.lien); }).catch(function () {}); }))];
    }))), carte(t('nouvelle_ecole'), formulaire('pile', function (d, f) {
      return api('ecoleCreer', d).then(function (x) { f.reset(); FLASH = { cle: 'fait' }; return rendre().then(function () { montrerLien(x.lien); }); });
    }, champ('nom_ecole', 'nom', { required: true }), champ('email_ecole', 'email', { type: 'email', dir: 'ltr' }), champ('jours', 'jours', { type: 'number', min: 1, max: 60, value: 14, required: true }), valider('creer'))));
  });
};
V.compte = function () {
  return h('div', null, h('h1', null, t('mon_compte')), carte(null, formulaire('pile', function (d, f) {
    return doubleMdp(d, function () { return api('changerMotDePasse', { ancien: d.ancien, nouveau: d.mot_de_passe }).then(function (r) { CSRF = r.csrf; f.reset(); dire('mdp_change'); }); });
  }, champ('ancien_mdp', 'ancien', { type: 'password', required: true, autocomplete: 'current-password' }), champ('nouveau_mdp', 'mot_de_passe', { type: 'password', required: true, minlength: 10, autocomplete: 'new-password' }), champ('confirmer_mdp', 'confirmation', { type: 'password', required: true, autocomplete: 'new-password' }), valider('enregistrer'))));
};

/* ----- routage et rendu ----- */
function menu() {
  if (!ME) return [];
  if (ME.editeur) return ['accueil', 'ecoles', 'sauvegardes', 'compte', 'aide'];
  if (ME.licence && ME.licence.etat === 'suspendu') return ['accueil'];
  var m = ['accueil', 'eleves'];
  if (bureau()) m.push('structure', 'enseignants', 'emploi', 'appel', 'absences', 'notes', 'bulletins');
  else if (est('enseignant')) m.push('structure', 'emploi', 'appel', 'notes');
  else if (est('parent')) m.push('emploi');
  if (!bureau() && est('parent')) m.push('bulletins');
  if (bureau() || est('comptable') || est('parent')) m.push('frais');
  m.push('annonces');
  if (bureau() || est('comptable') || est('enseignant')) m.push('statistiques');
  if (est('direction')) m = m.concat(ME.demo ? ['journal'] : ['comptes', 'reglages', 'sauvegardes', 'journal']);
  return m.concat(ME.demo ? ['aide'] : ['compte', 'aide']);
}
function rendre() {
  var tour = ++RENDU, p = location.hash.replace(/^#\/?/, '').split('/'), vue = p[0] || (ME ? 'accueil' : 'connexion'), arg = p[1];
  var publiques = ['aide', 'nouveautes', 'confidentialite', 'motdepasse'];
  var parent = vue === 'eleve' || vue === 'importer' ? 'eleves' : vue === 'recu' ? 'frais' : vue;
  if (ME && (vue === 'connexion' || vue === 'oublie' || (menu().indexOf(parent) < 0 && publiques.indexOf(vue) < 0) || (vue === 'importer' && !bureau()))) vue = parent = 'accueil';
  if (!ME && publiques.indexOf(vue) < 0 && vue !== 'oublie') vue = 'connexion';
  var nav = $('#nav'); nav.textContent = ''; nav.hidden = !ME; nav.setAttribute('aria-label', t('menu'));
  menu().forEach(function (m) { nav.append(h('a', { href: m === 'accueil' ? '#/' : '#/' + m, 'aria-current': m === parent ? 'page' : null }, t(m === 'compte' ? 'mon_compte' : m === 'eleves' ? menuEleves() : m))); });
  if (ME) nav.append(bouton('quitter', function () { api('deconnexion').then(function () { ME = null; return charger(); }).catch(function () {}); }));
  var pastille = $('#espace'); pastille.textContent = '';
  var pa = MultisiteEspace.pastille(ME && ME.espace, true); if (pa) { var n = MultisiteEspace.noeud(document, pa); if (pa.editeur) n.textContent = t('editeur'); n.title = ME.ecole || t('editeur'); pastille.append(n); }
  $('#sous').textContent = t('sous_titre');
  var bandeau = $('#bandeau'), l = ME && ME.licence; bandeau.textContent = ''; bandeau.hidden = !(l && l.etat !== 'actif');
  if (!bandeau.hidden) bandeau.append(t('b_' + l.etat) + ' ', l.etat === 'essai' && l.fin ? ltr(l.fin) : '');
  var z = h('div', null), m = $('#vue'); m.textContent = '';
  var flash = h('p', { id: 'flash', role: 'status', hidden: !FLASH, 'class': FLASH && FLASH.mauvais ? 'bad' : 'ok' }, FLASH ? t(FLASH.cle) : ''); FLASH = null;
  var demo = barreDemo(); if (demo) m.append(demo);
  m.append(flash, z);
  var fabrique = V[vue] || V.accueil;
  if (l && l.etat === 'suspendu' && vue === 'accueil') return Promise.resolve();
  var r = fabrique(arg, z);
  if (r instanceof Node) { z.append(r); return Promise.resolve(); }
  return r.catch(function () { /* l'erreur est déjà affichée */ }).then(function () { if (tour !== RENDU) z.remove(); });
}
function charger() {
  return api('moi').then(function (r) { ME = r.utilisateur; CSRF = r.csrf; return rendre(); });
}
window.addEventListener('hashchange', function () { rendre(); });

BasDePage.monter({
  nom: 'Nibras', version: VERSION, versionLien: '#/nouveautes', comparer: { urlSite: 'version.json' },
  copyright: '© 2026 JawlaDev — Tous droits réservés', copyrightLien: { texte: 'JawlaDev', href: 'https://jawladev.com' },
  liens: [{ label: 'Confidentialité', href: '#/confidentialite' }], actualiser: function () { location.reload(); },
  t: function (s) { var k = { '© 2026 JawlaDev — Tous droits réservés': 'pied_droits', 'Confidentialité': 'confidentialite', 'Actualiser': 'actualiser', 'version': 'version', 'nouveautés': 'nouveautes' }[s]; return k ? t(k) : s; },
  langues: [['fr', 'Français'], ['ar', 'العربية'], ['en', 'English']], langue: 'fr', cle: 'nibras',
  surLangue: function (code) { L = code; BoutonInstaller.maj({ langue: code }); ThemeDynamique.maj({ langue: code }); rendre(); }
});
L = document.documentElement.lang || 'fr';
BoutonInstaller.monter({ cible: '#installer', icone: 'icons/icon-192.png', langue: L, serviceWorker: 'sw.js', nom: 'Nibras' });
ThemeDynamique.monter({ langue: L, mode: 'travail', entete: '#entete' });
Naim.monter({ app: 'nibras', nomApp: 'Nibras' });
window.addEventListener('DOMContentLoaded', function () { charger().catch(function () {}); });
