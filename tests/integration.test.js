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
