// Serveur réel sur une base de test : droits, isolation entre écoles, licences, console signée, sauvegardes.
const test = require('node:test'), assert = require('node:assert');
const { demarrer, client, signer, ADMIN } = require('./serveur');
const MDP = 'mot-de-passe-d-essai';
const jeton = lien => lien.split('/').pop();

test('socle', async t => {
  const s = await demarrer(8791); t.after(s.arreter);
  const ed = client(s.base), dirA = client(s.base), dirB = client(s.base), prof = client(s.base);
  let A, B, profId, dirAId;

  await t.test('sources et données jamais servies ; CSRF exigé', async () => {
    for (const p of ['/src/bootstrap.php', '/data/x', '/.htaccess']) assert.strictEqual((await fetch(s.base + p)).status, 403, p);
    const c = client(s.base); await c.api('moi');
    assert.strictEqual((await c.api('connexion', { code: 'ADMIN' }, 'faux')).code, 401);
    assert.strictEqual((await c.api('comptes')).code, 401);
  });
  await t.test('éditeur : création de deux écoles', async () => {
    assert.strictEqual((await ed.connecter('ADMIN', ADMIN.identifiant, ADMIN.mdp)).utilisateur.editeur, true);
    A = await ed.api('ecoleCreer', { nom: 'École Alpha Essai', jours: 14 });
    B = await ed.api('ecoleCreer', { nom: 'École Bêta Essai', jours: 14 });
    assert.ok(A.lien && B.lien && A.code !== B.code);
    assert.strictEqual((await ed.api('comptes')).code, 403, 'l’éditeur ne lit pas les comptes d’une école');
  });
  await t.test('lien à usage unique et connexion', async () => {
    const c = client(s.base); await c.api('moi');
    assert.strictEqual((await c.api('motdepasse', { jeton: jeton(A.lien), mot_de_passe: 'court' })).err, 'mdp_court');
    assert.ok((await c.api('motdepasse', { jeton: jeton(A.lien), mot_de_passe: MDP })).ok);
    assert.strictEqual((await c.api('motdepasse', { jeton: jeton(A.lien), mot_de_passe: MDP })).err, 'lien');
    assert.ok((await c.api('motdepasse', { jeton: jeton(B.lien), mot_de_passe: MDP })).ok);
    assert.strictEqual((await dirA.connecter(A.code, 'direction', 'mauvais-mot-de-passe')).err, 'identifiants');
    assert.strictEqual((await dirA.connecter(B.code, 'personne', MDP)).err, 'identifiants');
    const r = await dirA.connecter(A.code, 'direction', MDP); assert.strictEqual(r.utilisateur.espace, A.code); dirAId = r.utilisateur.id;
    assert.ok((await dirB.connecter(B.code, 'direction', MDP)).ok);
  });
  await t.test('limite d’essais', async () => {
    const c = client(s.base); await c.api('moi');
    let dernier; for (let i = 0; i < 10; i++) dernier = await c.api('connexion', { code: B.code, identifiant: 'inconnu', mot_de_passe: 'x' });
    assert.strictEqual(dernier.code, 429);
  });
  await t.test('comptes et rôles', async () => {
    const r = await dirA.api('compteCreer', { identifiant: 'prof', nom: 'Prof Fictif', roles: ['enseignant', 'editeur'] }); assert.ok(r.lien);
    assert.strictEqual((await dirA.api('compteCreer', { identifiant: 'prof', nom: 'Autre', roles: ['parent'] })).err, 'existe');
    const c = client(s.base); await c.api('moi'); await c.api('motdepasse', { jeton: jeton(r.lien), mot_de_passe: MDP });
    const me = await prof.connecter(A.code, 'prof', MDP); profId = me.utilisateur.id; assert.deepStrictEqual(me.utilisateur.roles, ['enseignant']);
    for (const a of ['comptes', 'journal', 'sauvegardes', 'sauvegarder', 'ecoles', 'ecoleCreer']) assert.strictEqual((await prof.api(a)).code, 403, a);
    assert.strictEqual((await dirA.api('ecoles')).code, 403);
    assert.strictEqual((await dirA.api('compteModifier', { id: dirAId, roles: ['parent'], actif: true })).err, 'soi_meme');
  });
  await t.test('isolation entre écoles', async () => {
    const b = await dirB.api('comptes'); assert.deepStrictEqual(b.comptes.map(c => c.identifiant), ['direction']);
    assert.strictEqual((await dirB.api('compteModifier', { id: profId, roles: ['direction'], actif: false })).code, 404);
    assert.strictEqual((await dirB.api('compteLien', { id: profId })).code, 404);
    assert.ok((await dirB.api('journal')).journal.every(j => j.nom !== 'Prof Fictif'));
  });
  await t.test('sauvegarde et restauration d’une seule école', async () => {
    const sa = (await dirA.api('sauvegarder')).sauvegarde; assert.strictEqual(sa.espace, A.code);
    for (const a of ['sauvegardeFichier', 'restaurer']) assert.ok(!(await dirB.api(a, { id: sa.id, confirme: B.code })).ok, a + ' d’une autre école');
    assert.ok((await dirA.api('sauvegardeFichier', { id: sa.id })).fichier.base64);
    assert.ok((await dirA.api('compteModifier', { id: profId, roles: ['parent'], actif: false })).ok);
    assert.strictEqual((await prof.api('moi')).utilisateur, null, 'compte désactivé : session fermée');
    assert.strictEqual((await dirA.api('restaurer', { id: sa.id, confirme: 'autre chose' })).err, 'sauv_confirmation');
    assert.ok((await dirA.api('restaurer', { id: sa.id, confirme: A.code })).ok);
    assert.ok((await prof.connecter(A.code, 'prof', MDP)).ok, 'compte retrouvé après restauration');
    assert.deepStrictEqual((await dirB.api('comptes')).comptes.map(c => c.identifiant), ['direction']);
    assert.ok((await dirA.api('journal')).journal.some(j => j.action === 'restauration'), 'le journal survit à la restauration');
  });
  await t.test('console signée', async () => {
    const G = (p, o) => signer(s.base, 'GET', '/jawla-admin/v1/' + p, '', o), P = (p, d, o) => signer(s.base, 'POST', '/jawla-admin/v1/' + p, JSON.stringify(d), o);
    assert.strictEqual((await G('ping')).app, 'nibras');
    assert.strictEqual((await G('clients', { cle: 'x'.repeat(40) })).code, 401);
    assert.strictEqual((await G('clients', { temps: 1000 })).code, 401);
    const nonce = 'ab'.repeat(16); assert.strictEqual((await G('clients', { nonce })).code, 200); assert.strictEqual((await G('clients', { nonce })).code, 401, 'rejeu');
    const l = await G('clients'); assert.strictEqual(l.clients.length, 2); assert.doesNotMatch(JSON.stringify(l), /mot_de_passe|Prof Fictif|\$2y\$/);
    const idem = 'cd'.repeat(16), d = { nom: 'École Console Essai', contact_email: 'responsable@example.org', jours: 10 };
    const a = await P('evaluation', d, { idem }), b = await P('evaluation', d, { idem });
    assert.strictEqual(a.client.licence.statut, 'essai'); assert.strictEqual(a.client.id, b.client.id); assert.strictEqual((await G('clients')).clients.length, 3);
    const id = a.client.id;
    assert.strictEqual((await P('licence', { id, action: 'suspendre' })).client.licence.statut, 'suspendu');
    assert.strictEqual((await P('licence', { id, action: 'reactiver' })).client.licence.statut, 'essai');
    const conv = { id, action: 'convertir', type: 'annuel', fin: '2028-01-31', limite_utilisateurs: 50 };
    assert.strictEqual((await P('licence', conv)).client.licence.type, 'annuel'); assert.strictEqual((await P('licence', conv)).code, 409);
    assert.strictEqual((await P('licence', { id: 'e999', action: 'suspendre' })).code, 404);
    assert.strictEqual((await P('licence', { id, action: 'fin', date: '2028-02-30' })).code, 422);
    const sv = await P('sauvegarde', { espace: 'tous' }); assert.strictEqual(sv.echecs.length, 0);
    const liste = await G('sauvegardes'); const fa = liste.sauvegardes.find(x => x.espace === A.code), fed = liste.sauvegardes.find(x => x.espace === 'ADMIN');
    assert.strictEqual((await P('restauration', { id: fa.id, espace: 'ADMIN', confirme: 'admin' })).code, 409, 'école vers éditeur');
    assert.strictEqual((await P('restauration', { id: fed.id, espace: A.code, confirme: A.code })).code, 409, 'éditeur vers école');
    const lien = await G(`sauvegardes/${fa.id}/fichier`); assert.strictEqual((await fetch(lien.url)).status, 200); assert.strictEqual((await fetch(lien.url)).status, 404, 'usage unique');
  });
  await t.test('lot 2 : structure, élèves, droits par rôle et isolation', async () => {
    const ajout = async (c, liste, d) => { const r = await c.api('enregistrer', { liste, ...d }); assert.ok(r.ok, liste + ' ' + r.err); return r.id; };
    const annee = await ajout(dirA, 'annees', { libelle: '2026-2027', debut: '2026-09-01', fin: '2027-06-30', active: 1 });
    const niveau = await ajout(dirA, 'niveaux', { nom: '1AM', cycle: 'moyen' });
    const matiere = await ajout(dirA, 'matieres', { nom: 'Mathématiques' });
    const fiche = await ajout(dirA, 'enseignants', { nom: 'Prof Fictif', utilisateur_id: profId });
    const classe = await ajout(dirA, 'classes', { nom: '1AM A', annee_id: annee, niveau_id: niveau, capacite: 2 });
    const autre = await ajout(dirA, 'classes', { nom: '1AM B', annee_id: annee, niveau_id: niveau });
    await ajout(dirA, 'affectations', { classe_id: classe, matiere_id: matiere, enseignant_id: fiche });
    const eleve = d => dirA.api('eleveEnregistrer', { nom: 'Essai', sexe: 'f', naissance: '2015-03-12', regime: 'externe', etat: 'inscrit', ...d });
    const un = await eleve({ prenom: 'Une', classe_id: classe, consigne: 'Allergie fictive' }), deux = await eleve({ prenom: 'Deux', classe_id: autre });
    assert.ok((await eleve({ prenom: 'Trois', classe_id: classe })).ok);
    assert.strictEqual((await eleve({ prenom: 'Quatre', classe_id: classe })).err, 'classe_pleine');
    assert.strictEqual((await dirA.api('supprimer', { liste: 'niveaux', id: niveau })).err, 'utilise');
    // école B : rien de A n'est lisible ni reliable
    assert.strictEqual((await dirB.api('liste', { liste: 'classes' })).lignes.length, 0);
    for (const [a, d] of [['dossier', { id: un.id }], ['eleveSupprimer', { id: un.id, confirme: 'x' }], ['responsableEnregistrer', { eleve_id: un.id, nom: 'Intrus', lien: 'pere' }], ['supprimer', { liste: 'classes', id: autre }]])
      assert.strictEqual((await dirB.api(a, d)).code, 404, a);
    const anB = await ajout(dirB, 'annees', { libelle: '2026-2027', debut: '2026-09-01', fin: '2027-06-30', active: 1 });
    assert.strictEqual((await dirB.api('enregistrer', { liste: 'classes', nom: 'X', annee_id: anB, niveau_id: niveau })).code, 404);
    assert.strictEqual((await ed.api('eleves')).code, 403);
    // enseignant : sa classe seulement, sans coordonnées des familles
    await dirA.api('responsableEnregistrer', { eleve_id: un.id, nom: 'Parent Fictif', lien: 'mere', telephone: '0000 000 000' });
    assert.deepStrictEqual((await prof.api('eleves')).eleves.map(e => e.prenom).sort(), ['Trois', 'Une']);
    const vu = await prof.api('dossier', { id: un.id }); assert.strictEqual(vu.eleve.consigne, 'Allergie fictive'); assert.strictEqual(vu.eleve.naissance, undefined); assert.deepStrictEqual(vu.responsables, []);
    assert.strictEqual((await prof.api('dossier', { id: deux.id })).code, 404);
    for (const a of ['eleveEnregistrer', 'importer', 'exporter', 'enregistrer', 'chiffres']) assert.strictEqual((await prof.api(a)).code, 403, a);
    assert.strictEqual((await prof.api('liste', { liste: 'enseignants' })).code, 403);
    // parent : son enfant seulement
    const inv = await dirA.api('compteCreer', { identifiant: 'parent1', nom: 'Parent Deux', roles: ['parent'] });
    const par = client(s.base); await par.api('moi'); await par.api('motdepasse', { jeton: jeton(inv.lien), mot_de_passe: MDP }); await par.connecter(A.code, 'parent1', MDP);
    assert.deepStrictEqual((await par.api('eleves')).eleves, []);
    const idPar = (await dirA.api('comptesLies', { role: 'parent' })).comptes[0].id;
    assert.ok((await dirA.api('responsableEnregistrer', { eleve_id: deux.id, nom: 'Parent Deux', lien: 'pere', utilisateur_id: idPar })).ok);
    assert.deepStrictEqual((await par.api('eleves')).eleves.map(e => e.prenom), ['Deux']);
    assert.strictEqual((await par.api('dossier', { id: un.id })).code, 404);
    assert.strictEqual((await par.api('liste', { liste: 'classes' })).code, 403);
    // import : aperçu, puis tout ou rien
    const csv = 'nom;prenom;sexe;naissance;classe;responsable;telephone\nImport;Alpha;f;12/03/2015;1AM B;Resp Fictif;0000 000 000\nImport;Beta;x;2015-01-01;1AM B;;\n';
    const ap = await dirA.api('importer', { csv, appliquer: 1 }); assert.strictEqual(ap.applique, false); assert.deepStrictEqual(ap.erreurs, [{ ligne: 3, err: 'champ' }]);
    assert.ok(!(await dirA.api('eleves')).eleves.some(e => e.nom === 'Import'));
    assert.strictEqual((await dirA.api('importer', { csv: csv.replace(';x;', ';m;'), appliquer: 1 })).applique, true);
    // journal, export, suppression avec sauvegarde préalable, restauration
    assert.ok((await dirA.api('journal')).journal.some(j => j.action === 'dossier_vu' && j.cible === 'eleve:' + un.id));
    const exp = await dirA.api('exporter'); assert.doesNotMatch(JSON.stringify(exp), /mot_de_passe|\$2y\$/);
    const m = (await dirA.api('dossier', { id: un.id })).eleve.matricule;
    assert.strictEqual((await dirA.api('eleveSupprimer', { id: un.id, confirme: 'faux' })).err, 'confirmation');
    const sv = (await dirA.api('sauvegarder')).sauvegarde;
    assert.ok((await dirA.api('eleveSupprimer', { id: un.id, confirme: m })).ok);
    assert.strictEqual((await dirA.api('dossier', { id: un.id })).code, 404);
    assert.ok((await dirA.api('restaurer', { id: sv.id, confirme: A.code })).ok);
    assert.strictEqual((await dirA.api('dossier', { id: un.id })).responsables[0].nom, 'Parent Fictif');
  });
  await t.test('lot 3 : emploi du temps sans conflit, appel, justification et cartes', async () => {
    const lignes = async l => (await dirA.api('liste', { liste: l })).lignes;
    const [classe, autre] = (await lignes('classes')).map(c => c.id), matiere = (await lignes('matieres'))[0].id, fiche = (await lignes('enseignants'))[0].id;
    const prof2 = (await dirA.api('enregistrer', { liste: 'enseignants', nom: 'Prof Deux' })).id, salle = (await dirA.api('enregistrer', { liste: 'salles', nom: 'S1' })).id;
    const jour = new Intl.DateTimeFormat('en-CA', { timeZone: 'Africa/Algiers' }).format(new Date()), sem = new Date(jour + 'T12:00:00Z').getUTCDay();
    const tr = await dirA.api('tempsRegler', { jours: [0, 1, 2, 3, 4, 5, 6] }); assert.ok(tr.ok, JSON.stringify(tr));
    const cours = d => dirA.api('creneauEnregistrer', { classe_id: classe, matiere_id: matiere, enseignant_id: fiche, salle_id: salle, jour: sem, debut: '08:00', fin: '09:00', ...d });
    const k = await cours({}); assert.ok(k.ok, k.err);
    assert.strictEqual((await cours({ enseignant_id: prof2, salle_id: '', debut: '08:30', fin: '09:30' })).err, 'conflit_classe');
    assert.strictEqual((await cours({ classe_id: autre, salle_id: '' })).err, 'conflit_enseignant');
    assert.strictEqual((await cours({ classe_id: autre, enseignant_id: prof2 })).err, 'conflit_salle');
    assert.ok((await cours({ classe_id: autre, enseignant_id: prof2, salle_id: '' })).ok);
    assert.ok((await cours({ debut: '09:00', fin: '10:00' })).ok, 'deux créneaux qui se touchent');
    assert.strictEqual((await cours({ debut: '11:00', fin: '10:00' })).err, 'heure');
    assert.ok((await cours({ id: k.id, fin: '08:45' })).ok, 'un créneau ne se gêne pas lui-même');
    assert.ok((await dirA.api('enregistrer', { liste: 'disponibilites', enseignant_id: prof2, jour: String(sem), debut: '14:00', fin: '16:00' })).ok);
    assert.deepStrictEqual((await cours({ enseignant_id: prof2, salle_id: '', debut: '11:00', fin: '12:00' })).alertes, ['disponibilite']);
    // deux saisies simultanées du même horaire : une seule passe
    const course = await Promise.all([cours({ debut: '13:00', fin: '14:00' }), dirA.api('creneauEnregistrer', { classe_id: autre, matiere_id: matiere, enseignant_id: fiche, jour: sem, debut: '13:00', fin: '14:00' })]);
    assert.strictEqual(course.filter(r => r.ok).length, 1);
    for (const a of ['creneauEnregistrer', 'creneauSupprimer', 'tempsRegler', 'absences', 'justifier', 'cartes', 'carteRenouveler']) assert.strictEqual((await prof.api(a)).code, 403, a);
    assert.strictEqual((await dirB.api('grille')).creneaux.length, 0);
    assert.strictEqual((await dirB.api('creneauSupprimer', { id: k.id })).code, 404);
    // appel : classe de moyen, donc par séance ; l'enseignant ne voit que ses cours
    const sp = (await prof.api('seances')).seances;
    assert.ok(sp.length && sp.every(x => x.classe_id === classe || x.classe_id === autre));
    const s = sp.find(x => x.cle === 'c' + k.id), ref = { classe_id: s.classe_id, date: jour, cle: s.cle };
    const feuille = await prof.api('appel', ref); assert.ok(feuille.eleves.length);
    const presences = feuille.eleves.map((e, i) => ({ id: e.id, etat: i ? 'present' : 'absent' })), absent = presences[0].id;
    assert.ok((await prof.api('appelEnregistrer', { ...ref, presences })).ok);
    assert.strictEqual((await prof.api('appelEnregistrer', { ...ref, presences: [{ id: 999999, etat: 'absent' }] })).code, 404);
    const coursDeux = (await dirA.api('seances')).seances.find(x => !sp.some(y => y.cle === x.cle && y.classe_id === x.classe_id));
    assert.strictEqual((await prof.api('appel', { classe_id: coursDeux.classe_id, date: jour, cle: coursDeux.cle })).code, 404);
    assert.strictEqual((await dirB.api('appel', ref)).code, 404);
    const hier = new Date(new Date(jour + 'T12:00:00Z') - 7 * 864e5).toISOString().slice(0, 10);
    assert.strictEqual((await prof.api('appelEnregistrer', { ...ref, date: hier, presences })).err, 'appel_clos');
    assert.ok((await dirA.api('appelEnregistrer', { ...ref, date: hier, presences })).ok);
    // justification conservée tant que l'état ne change pas
    const abs = (await dirA.api('absences', { du: hier, au: jour })).absences.find(a => a.date === jour && a.eleve_id === absent);
    assert.ok((await dirA.api('justifier', { seance_id: abs.seance_id, eleve_id: absent, motif: 'Motif fictif' })).ok);
    assert.strictEqual((await dirB.api('justifier', { seance_id: abs.seance_id, eleve_id: absent, motif: 'x' })).code, 404);
    await prof.api('appelEnregistrer', { ...ref, presences });
    const apres = (await prof.api('appel', ref)).eleves.find(e => e.id === absent); assert.strictEqual(apres.motif, null, 'motif caché à l’enseignant');
    assert.strictEqual((await dirA.api('appel', ref)).eleves.find(e => e.id === absent).motif, 'Motif fictif');
    assert.ok((await dirA.api('journal')).journal.some(j => j.action === 'appel_modifie'));
    // cartes : identifiant aléatoire, remplaçable
    const c1 = (await dirA.api('cartes', { classe_id: classe })).cartes, avant = c1[0].jeton; assert.match(avant, /^[0-9a-f]{24}$/);
    await dirA.api('carteRenouveler', { eleve_id: c1[0].id });
    assert.notStrictEqual((await dirA.api('cartes', { classe_id: classe })).cartes.find(c => c.id === c1[0].id).jeton, avant);
    assert.strictEqual((await dirB.api('cartes', { classe_id: classe })).code, 404);
    // sauvegarde et restauration reprennent emploi du temps et appels
    const sv = (await dirA.api('sauvegarder')).sauvegarde; assert.ok(sv);
    await dirA.api('creneauSupprimer', { id: k.id });
    assert.ok((await dirA.api('restaurer', { id: sv.id, confirme: A.code })).ok);
    assert.ok((await dirA.api('grille')).creneaux.some(x => x.id === k.id));
    assert.ok((await dirA.api('absences', { du: hier, au: jour })).absences.length);
  });
  await t.test('lot 4 : notes, circuit de validation, bulletins et droits', async () => {
    const ctx = await dirA.api('notesContexte'); assert.strictEqual(ctx.periodes.length, 3); assert.strictEqual(ctx.types.length, 3);
    const c = ctx.classes.find(x => x.matieres.length), m = c.matieres[0].id, periode = ctx.periodes[0].id, ref = { classe_id: c.id, periode_id: periode };
    const eleves = (await dirA.api('eleves')).eleves.filter(e => e.classe_id === c.id), un = eleves[0].id;
    const cp = (await prof.api('notesContexte')).classes; assert.ok(cp.length && cp.every(x => x.matieres.every(y => y.id === m)));
    const ev = await prof.api('evaluationEnregistrer', { ...ref, matiere_id: m, type_id: ctx.types[0].id, date: '2026-10-01' }); assert.ok(ev.ok, ev.err);
    const ev2 = await prof.api('evaluationEnregistrer', { ...ref, matiere_id: m, type_id: ctx.types[2].id, date: '2026-10-15' });
    assert.strictEqual((await prof.api('notesSaisir', { id: ev.id, notes: [{ id: un, note: '21', absent: 'non' }] })).err, 'note');
    assert.strictEqual((await prof.api('notesSaisir', { id: ev.id, notes: [{ id: 999999, note: '1' }] })).code, 404);
    assert.ok((await prof.api('notesSaisir', { id: ev.id, notes: [{ id: un, note: '12' }] })).ok);
    assert.ok((await prof.api('notesSaisir', { id: ev2.id, notes: [{ id: un, note: '15,50' }] })).ok);
    const autre = (await dirA.api('enregistrer', { liste: 'matieres', nom: 'Histoire' })).id;
    assert.strictEqual((await prof.api('evaluationEnregistrer', { ...ref, matiere_id: autre, type_id: ctx.types[0].id, date: '2026-10-01' })).code, 404);
    assert.strictEqual((await dirB.api('evaluation', { id: ev.id })).code, 404);
    assert.strictEqual((await dirB.api('bulletin', { eleve_id: un, periode_id: periode })).code, 404);
    for (const a of ['notesEtat', 'notesRegler']) assert.strictEqual((await prof.api(a, ref)).code, 403, a);
    assert.strictEqual((await prof.api('enregistrer', { liste: 'types_eval', nom: 'X', poids: 1 })).code, 403);
    assert.strictEqual((await prof.api('bulletin', { eleve_id: un, periode_id: periode })).code, 404);
    // moyenne : (12×1 + 15,5×2) / 3
    assert.strictEqual((await dirA.api('notesClasse', ref)).moyennes.find(x => x.eleve_id === un).generale, 14.33);
    assert.ok((await prof.api('appreciationsEnregistrer', { ...ref, matiere_id: m, textes: [{ id: un, texte: 'Bien' }] })).ok);
    // validation : l'enseignant ne saisit plus
    assert.ok((await dirA.api('notesEtat', { ...ref, etat: 'valide' })).ok);
    assert.strictEqual((await prof.api('notesSaisir', { id: ev.id, notes: [{ id: un, note: '20' }] })).err, 'notes_closes');
    // parent : rien avant publication, puis le sien seulement
    const inv = await dirA.api('compteCreer', { identifiant: 'parent4', nom: 'Parent Quatre', roles: ['parent'] });
    const par = client(s.base); await par.api('moi'); await par.api('motdepasse', { jeton: jeton(inv.lien), mot_de_passe: MDP }); await par.connecter(A.code, 'parent4', MDP);
    const idPar = (await dirA.api('comptesLies', { role: 'parent' })).comptes.find(x => x.identifiant === 'parent4').id;
    assert.ok((await dirA.api('responsableEnregistrer', { eleve_id: un, nom: 'Parent Quatre', lien: 'pere', utilisateur_id: idPar })).ok);
    assert.strictEqual((await par.api('bulletin', { eleve_id: un, periode_id: periode })).code, 404);
    assert.ok((await dirA.api('notesEtat', { ...ref, etat: 'publie' })).ok);
    assert.strictEqual((await par.api('bulletins')).bulletins.length, 1);
    const b = (await par.api('bulletin', { eleve_id: un, periode_id: periode })).bulletin; assert.strictEqual(b.generale, 14.33); assert.strictEqual(b.matieres.find(x => x.appreciation).appreciation, 'Bien');
    assert.strictEqual((await par.api('bulletin', { eleve_id: eleves[1].id, periode_id: periode })).code, 404);
    for (const a of ['notesContexte', 'notesClasse', 'evaluation']) assert.strictEqual((await par.api(a, { ...ref, id: ev.id })).code, 403, a);
    // correction après publication : le bulletin remis ne change qu'à la réédition, et la correction est tracée
    assert.ok((await dirA.api('notesSaisir', { id: ev.id, notes: [{ id: un, note: '18' }] })).ok);
    assert.strictEqual((await par.api('bulletin', { eleve_id: un, periode_id: periode })).bulletin.generale, 14.33);
    await dirA.api('notesEtat', { ...ref, etat: 'publie' });
    assert.strictEqual((await par.api('bulletin', { eleve_id: un, periode_id: periode })).bulletin.generale, 16.33);
    assert.ok((await dirA.api('journal')).journal.some(j => j.action === 'note_corrigee'));
    const sv = (await dirA.api('sauvegarder')).sauvegarde;
    await dirA.api('notesEtat', { ...ref, etat: 'saisie' });
    assert.strictEqual((await par.api('bulletins')).bulletins.length, 0);
    assert.ok((await dirA.api('restaurer', { id: sv.id, confirme: A.code })).ok);
    assert.strictEqual((await dirA.api('bulletin', { eleve_id: un, periode_id: periode })).publie, true);
  });
  await t.test('lot 5 : frais, reçus sans trou sous concurrence, remises et impayés', async () => {
    const ctx = await dirA.api('fraisContexte'), classe = ctx.classes[0].id;
    const eleves = (await dirA.api('eleves')).eleves.filter(e => e.classe_id === classe), un = eleves[0].id;
    const tarif = await dirA.api('fraisEnregistrer', { libelle: 'Tarif fictif', categorie: 'scolarite', montant: '100,50', echeances: 3, intervalle: 3 }); assert.ok(tarif.ok, tarif.err);
    const g = { frais_id: tarif.id, cible: 'classe', id: classe, premiere: '2026-01-31' };
    assert.strictEqual((await dirA.api('echeancierGenerer', g)).eleves, eleves.length);
    assert.strictEqual((await dirA.api('echeancierGenerer', g)).eleves, 0, 'jamais facturé deux fois');
    let c = await dirA.api('compteEleve', { eleve_id: un });
    assert.deepStrictEqual(c.echeances.map(d => d.date_due), ['2026-01-31', '2026-04-30', '2026-07-31']); assert.strictEqual(c.solde, 30150);
    for (const m of ['0', '-5', '1e3', '10,555']) assert.strictEqual((await dirA.api('encaisser', { eleve_id: un, montant: m, mode: 'especes', date: '2026-12-01' })).err, 'montant', m);
    // douze encaissements simultanés : numéros 1 à 12, sans trou ni doublon ; un refus ne consomme pas de numéro
    const payer = m => dirA.api('encaisser', { eleve_id: un, montant: m, mode: 'especes', date: '2026-12-01' });
    assert.strictEqual((await payer('999')).err, 'trop_percu');
    const lot = await Promise.all(Array.from({ length: 12 }, () => payer('10')));
    assert.ok(lot.every(r => r.ok), JSON.stringify(lot.find(r => !r.ok)));
    c = await dirA.api('compteEleve', { eleve_id: un });
    assert.deepStrictEqual(c.recus.map(r => Number(r.numero)).sort((a, b) => a - b), Array.from({ length: 12 }, (_, i) => i + 1));
    assert.deepStrictEqual(c.echeances.map(d => d.paye), [10050, 1950, 0], 'la plus ancienne d’abord'); assert.strictEqual(c.solde, 30150 - 12000);
    // annulation : le numéro reste, la somme redevient due
    const premier = c.recus[c.recus.length - 1].id;
    assert.strictEqual((await dirA.api('recuAnnuler', { id: premier, motif: '' })).err, 'champ_requis');
    assert.ok((await dirA.api('recuAnnuler', { id: premier, motif: 'Erreur fictive' })).ok);
    assert.strictEqual((await dirA.api('recuAnnuler', { id: premier, motif: 'x' })).err, 'deja_annule');
    assert.strictEqual((await dirA.api('compteEleve', { eleve_id: un })).solde, 30150 - 11000);
    assert.strictEqual(Number((await dirA.api('recu', { id: (await payer('1')).id })).recu.numero), 13);
    // remise motivée, direction seulement ; impayés
    const d3 = c.echeances[2].id;
    assert.strictEqual((await dirA.api('remise', { id: d3, remise: '50', motif: '' })).err, 'champ_requis');
    assert.ok((await dirA.api('remise', { id: d3, remise: '50', motif: 'Fratrie' })).ok);
    assert.ok((await dirA.api('impayes')).impayes.some(x => x.eleve_id === un));
    // droits et isolation
    for (const a of ['fraisContexte', 'compteEleve', 'encaisser', 'impayes', 'recu', 'echeancierGenerer']) assert.strictEqual([403, 404].includes((await prof.api(a, { eleve_id: un, id: premier })).code), true, a);
    assert.strictEqual((await dirB.api('compteEleve', { eleve_id: un })).code, 404);
    assert.strictEqual((await dirB.api('recu', { id: premier })).code, 404);
    assert.strictEqual((await dirB.api('recuAnnuler', { id: premier, motif: 'x' })).code, 404);
    const par = client(s.base); await par.connecter(A.code, 'parent4', MDP);
    assert.ok((await par.api('compteEleve', { eleve_id: un })).ok); assert.ok((await par.api('recu', { id: premier })).ok);
    assert.strictEqual((await par.api('compteEleve', { eleve_id: eleves[1].id })).code, 404);
    for (const a of ['encaisser', 'impayes', 'recuAnnuler', 'fraisContexte', 'remise']) assert.strictEqual((await par.api(a, { eleve_id: un, id: premier })).code, 403, a);
    // restauration : les numéros déjà remis ne sont pas réutilisés
    const sv = (await dirA.api('sauvegarder')).sauvegarde;
    await payer('1'); // reçu 14, donné à la famille
    assert.ok((await dirA.api('restaurer', { id: sv.id, confirme: A.code })).ok);
    assert.strictEqual(Number((await dirA.api('recu', { id: (await payer('1')).id })).recu.numero), 15);
    // suppression du dossier : les reçus restent, sans le nom
    const m = (await dirA.api('dossier', { id: un })).eleve.matricule;
    assert.ok((await dirA.api('eleveSupprimer', { id: un, confirme: m })).ok);
    const r = (await dirA.api('recu', { id: premier })).recu; assert.strictEqual(r.donnees.eleve.nom, '—'); assert.strictEqual(r.donnees.eleve.matricule, m);
  });
  await t.test('lot 6 : parcours parent, annonces, motif proposé et statistiques', async () => {
    const par = client(s.base); await par.connecter(A.code, 'parent1', MDP);
    let sv = await par.api('suivi'); assert.strictEqual(sv.enfants.length, 1); const enfant = sv.enfants[0].id;
    const classe = (await dirA.api('dossier', { id: enfant })).eleve.classe_id;
    const autre = (await dirA.api('fraisContexte')).classes.find(c => c.id !== classe).id;
    const pub = d => dirA.api('annoncePublier', { titre: 'Annonce', texte: 'Texte fictif', ...d });
    assert.ok((await pub({ cible: 'ecole', cible_id: 0 })).ok); assert.ok((await pub({ cible: 'classe', cible_id: classe })).ok); assert.ok((await pub({ cible: 'classe', cible_id: autre })).ok);
    assert.strictEqual((await dirB.api('annoncePublier', { cible: 'classe', cible_id: classe, titre: 'Xx', texte: 'x' })).code, 403);
    assert.strictEqual((await par.api('annoncePublier', { cible: 'ecole', cible_id: 0, titre: 'Xx', texte: 'x' })).code, 403);
    assert.strictEqual((await prof.api('annoncePublier', { cible: 'ecole', cible_id: 0, titre: 'Xx', texte: 'x' })).code, 403, 'un enseignant n’écrit qu’à ses classes');
    assert.strictEqual((await par.api('suivi')).non_lues, 2);
    const vues = (await par.api('annonces')).annonces; assert.strictEqual(vues.length, 2); assert.ok(vues.every(a => a.lectures === undefined));
    assert.strictEqual((await par.api('suivi')).non_lues, 0);
    const chez = (await dirA.api('annonces')).annonces; assert.strictEqual(chez.find(a => a.cible === 'classe' && a.cible_id === classe).lectures.lus, 1);
    assert.strictEqual((await dirB.api('annonces')).annonces.length, 0);
    assert.strictEqual((await dirB.api('annonceRetirer', { id: chez[0].id })).code, 404);
    assert.strictEqual((await par.api('annonceRetirer', { id: chez[0].id })).code, 403);
    // motif proposé par le parent, justifié par le bureau
    const jour = new Intl.DateTimeFormat('en-CA', { timeZone: 'Africa/Algiers' }).format(new Date());
    const s1 = (await dirA.api('seances')).seances.find(x => x.classe_id === classe);
    const ref = { classe_id: classe, date: jour, cle: s1.cle };
    assert.ok((await dirA.api('appelEnregistrer', { ...ref, presences: [{ id: enfant, etat: 'absent' }] })).ok);
    const abs = (await par.api('dossier', { id: enfant })).absences.find(a => a.date === jour && a.cle === s1.cle);
    assert.ok((await par.api('motifProposer', { seance_id: abs.seance_id, eleve_id: enfant, motif: 'Motif fictif' })).ok);
    assert.strictEqual((await dirA.api('motifProposer', { seance_id: abs.seance_id, eleve_id: enfant, motif: 'x' })).code, 404);
    const autreEnfant = (await dirA.api('eleves')).eleves.find(e => e.id !== enfant).id;
    assert.strictEqual((await par.api('motifProposer', { seance_id: abs.seance_id, eleve_id: autreEnfant, motif: 'x' })).code, 404);
    const vu = (await dirA.api('absences', {})).absences.find(a => a.eleve_id === enfant && a.motif_parent); assert.strictEqual(Number(vu.justifie), 0);
    // statistiques : agrégats selon le rôle
    const st = await dirA.api('statistiques'); assert.ok(st.classes.length && st.encaissements.length && Array.isArray(st.moyennes)); assert.doesNotMatch(JSON.stringify(st), /Essai|matricule/);
    const sp = await prof.api('statistiques'); assert.ok(sp.classes && !sp.encaissements && sp.classes.length < st.classes.length + 1);
    assert.strictEqual((await par.api('statistiques')).code, 403);
  });
  await t.test('démonstration : cinq rôles, actions bloquées, invisible ailleurs', async () => {
    const c = client(s.base); const r = await c.connecter('DEMO', 'demo', 'demo'); assert.strictEqual(r.utilisateur.demo, true);
    assert.strictEqual((await c.api('eleves')).eleves.length, 6);
    for (const a of ['changerMotDePasse', 'compteCreer', 'sauvegarder', 'eleveSupprimer']) assert.strictEqual((await c.api(a)).err, 'demo', a);
    for (const [role, n] of [['secretariat', 6], ['enseignant', 2], ['comptable', 6], ['parent', 2]]) {
      assert.ok((await c.api('demoRole', { role })).ok, role); assert.strictEqual((await c.api('eleves')).eleves.length, n, role);
    }
    await c.api('demoRole', { role: 'enseignant' });
    assert.ok((await c.api('seances')).seances.length && (await c.api('grille')).creneaux.length);
    await c.api('demoRole', { role: 'parent' });
    const bul = (await c.api('bulletins')).bulletins; assert.ok(bul.length);
    assert.ok((await c.api('bulletin', { eleve_id: bul[0].eleve_id, periode_id: bul[0].periode_id })).bulletin.generale > 0);
    await c.api('demoRole', { role: 'parent' });
    assert.strictEqual((await c.api('suivi')).enfants.length, 2); assert.strictEqual((await c.api('annonces')).annonces.length, 2);
    await c.api('demoRole', { role: 'comptable' });
    assert.ok((await c.api('statistiques')).encaissements.length);
    await c.api('demoRole', { role: 'direction' });
    const stats = await c.api('statistiques'); assert.ok(stats.moyennes.find(m => m.classe === '1AM A').generale > 0);
    await c.api('demoRole', { role: 'comptable' });
    assert.ok((await c.api('impayes')).impayes.length);
    for (const a of ['grille', 'seances']) assert.strictEqual((await c.api(a)).code, 403, a);
    await c.api('demoRole', { role: 'parent' });
    assert.ok((await c.api('grille')).creneaux.every(k => ['1AM A', '5AP A'].includes(k.classe)));
    assert.strictEqual((await dirA.api('demoRole', { role: 'direction' })).code, 403);
    assert.ok(!(await ed.api('ecoles')).ecoles.some(e => e.code === 'DEMO'));
    assert.ok(!(await signer(s.base, 'GET', '/jawla-admin/v1/clients')).clients.some(x => x.nom === 'École Démo'));
  });
  await t.test('licence suspendue : accès coupé, journal intact', async () => {
    const id = (await ed.api('ecoles')).ecoles.find(e => e.code === B.code).id;
    await ed.api('ecoleLicence', { id, operation: 'suspendre' });
    assert.strictEqual((await dirB.api('comptes')).err, 'suspendu');
    await ed.api('ecoleLicence', { id, operation: 'reactiver' });
    await ed.api('ecoleLicence', { id, operation: 'fin', date: new Date(Date.now() - 3 * 86400000).toISOString().slice(0, 10) });
    assert.ok((await dirB.api('comptes')).ok, 'grâce : lecture');
    assert.strictEqual((await dirB.api('compteCreer', { identifiant: 'abc', nom: 'Essai', roles: ['parent'] })).err, 'lecture_seule');
  });
});
