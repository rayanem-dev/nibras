// Parcours de tous les écrans : éditeur, direction, enseignant et visiteur, FR / EN / AR, clair / sombre, 390 px et ordinateur.
// Refuse toute erreur JavaScript, tout appel en échec, tout débordement et tout recouvrement entre boutons flottants.
const { chromium } = require('playwright');
const { demarrer, client, ADMIN } = require('./serveur');
const MDP = 'mot-de-passe-d-essai';

(async () => {
  const s = await demarrer(8792), ed = client(s.base), problemes = [];
  await ed.connecter('ADMIN', ADMIN.identifiant, ADMIN.mdp);
  const e = await ed.api('ecoleCreer', { nom: 'École Démo Parcours', jours: 14 });
  const c = client(s.base); await c.api('moi'); await c.api('motdepasse', { jeton: e.lien.split('/').pop(), mot_de_passe: MDP });
  const dir = client(s.base); await dir.connecter(e.code, 'direction', MDP);
  const p = await dir.api('compteCreer', { identifiant: 'prof', nom: 'Prof Fictif', roles: ['enseignant'] });
  await c.api('motdepasse', { jeton: p.lien.split('/').pop(), mot_de_passe: MDP });

  const poser = async (liste, d) => (await dir.api('enregistrer', { liste, ...d })).id;
  const annee = await poser('annees', { libelle: '2026-2027', debut: '2026-09-01', fin: '2027-06-30', active: 1 }), niveau = await poser('niveaux', { nom: '1AM', cycle: 'moyen' });
  const classe = await poser('classes', { nom: '1AM A', annee_id: annee, niveau_id: niveau });
  const eleve = (await dir.api('eleveEnregistrer', { nom: 'Exemple', prenom: 'Lina', sexe: 'f', naissance: '2015-03-12', regime: 'externe', etat: 'inscrit', classe_id: classe, consigne: 'Allergie fictive' })).id;
  await dir.api('responsableEnregistrer', { eleve_id: eleve, nom: 'Responsable Fictif', lien: 'mere', telephone: '0000 000 000' });

  const matiere = await poser('matieres', { nom: 'Mathématiques' }), fiche = await poser('enseignants', { nom: 'Enseignant Fictif' });
  await dir.api('tempsRegler', { jours: [0, 1, 2, 3, 4, 5, 6] });
  const aujourdhui = new Intl.DateTimeFormat('en-CA', { timeZone: 'Africa/Algiers' }).format(new Date());
  const cours = (await dir.api('creneauEnregistrer', { classe_id: classe, matiere_id: matiere, enseignant_id: fiche, jour: new Date(aujourdhui + 'T12:00:00Z').getUTCDay(), debut: '08:00', fin: '09:00' })).id;
  const feuille = `appel/${classe}_${aujourdhui}_c${cours}`;
  await dir.api('appelEnregistrer', { classe_id: classe, date: aujourdhui, cle: 'c' + cours, presences: [{ id: eleve, etat: 'absent' }] });

  await dir.api('enregistrer', { liste: 'coefficients', niveau_id: niveau, matiere_id: matiere, coefficient: 4 });
  const ctx = await dir.api('notesContexte'), periode = ctx.periodes[0].id;
  const eval_ = (await dir.api('evaluationEnregistrer', { classe_id: classe, matiere_id: matiere, periode_id: periode, type_id: ctx.types[0].id, date: aujourdhui })).id;
  await dir.api('notesSaisir', { id: eval_, notes: [{ id: eleve, note: '14' }] });

  const tarif = (await dir.api('fraisEnregistrer', { libelle: 'Tarif fictif', categorie: 'scolarite', montant: '1000', echeances: 3, intervalle: 3 })).id;
  await dir.api('echeancierGenerer', { frais_id: tarif, cible: 'classe', id: classe, premiere: '2026-09-05' });
  const recu = (await dir.api('encaisser', { eleve_id: eleve, montant: '500', mode: 'especes', date: aujourdhui })).id;

  await dir.api('annoncePublier', { cible: 'ecole', cible_id: 0, titre: 'Annonce fictive', texte: 'Texte de démonstration' });

  const demo = ['', 'eleves', 'aide', 'annonces'];
  const profils = {
    demoBureau: [['DEMO', 'demo', 'demo'], [...demo, 'structure', 'enseignants', 'emploi', 'appel', 'appel/cartes', 'absences', 'notes', 'bulletins', 'frais', 'statistiques', 'journal', 'eleve/nouveau', 'importer']],
    demoProf: [['DEMO', 'demo-prof', 'demo'], [...demo, 'structure', 'emploi', 'appel', 'notes', 'statistiques']],
    demoParent: [['DEMO', 'demo-parent', 'demo'], [...demo, 'emploi', 'bulletins', 'frais']],
    demoComptable: [['DEMO', 'demo-comptable', 'demo'], [...demo, 'frais', 'statistiques']],
    visiteur: [null, ['', 'oublie', 'aide', 'nouveautes', 'confidentialite', 'motdepasse/inconnu']],
    editeur: [['ADMIN', ADMIN.identifiant, ADMIN.mdp], ['', 'ecoles', 'sauvegardes', 'compte', 'aide']],
    direction: [[e.code, 'direction', MDP], ['', 'eleves', `eleve/${eleve}`, 'eleve/nouveau', 'importer', 'structure', 'enseignants', 'emploi', 'appel', feuille, 'appel/cartes', 'absences', 'notes', `notes/e_${eval_}`, `notes/a_${classe}_${periode}_0`, 'bulletins', `bulletins/${eleve}_${periode}`, 'frais', `frais/${eleve}`, `recu/${recu}`, 'annonces', 'statistiques', 'comptes', 'reglages', 'sauvegardes', 'journal', 'compte', 'aide', 'nouveautes']],
    enseignant: [[e.code, 'prof', MDP], ['', 'eleves', 'structure', 'annonces', 'statistiques', 'compte', 'aide']],
  };
  const navigateur = await chromium.launch(process.env.CHROMIUM ? { executablePath: process.env.CHROMIUM } : {});
  let ecrans = 0;
  for (const [largeur, hauteur] of [[390, 844], [1280, 800]]) {
    for (const [profil, [acces, routes]] of Object.entries(profils)) {
      const page = await navigateur.newPage({ viewport: { width: largeur, height: hauteur } });
      let ou = profil;
      page.on('pageerror', x => problemes.push(`${ou} : ${x.message}`));
      // themedynamique.json est l'interrupteur facultatif du thème de saison : son absence est normale.
      const facultatif = u => u.endsWith('/themedynamique.json');
      page.on('console', m => m.type() === 'error' && !facultatif(m.location().url || '') && problemes.push(`${ou} : ${m.text()}`));
      page.on('response', r => r.status() >= 400 && !facultatif(r.url()) && problemes.push(`${ou} : ${r.status()} ${r.url()} ${(r.request().postData() || '').replace(/"mot_de_passe":"[^"]*"/, '')}`));
      await page.route('https://naim.jawladev.com/**', r => r.abort());
      await page.goto(s.base + '/');
      if (acces) {
        await page.fill('input[name=code]', acces[0]); await page.fill('input[name=identifiant]', acces[1]); await page.fill('input[name=mot_de_passe]', acces[2]);
        await page.click('form button[type=submit]'); await page.waitForSelector('nav:not([hidden])');
      }
      for (const langue of ['fr', 'en', 'ar']) for (const theme of ['light', 'dark']) {
        await page.evaluate(t => BasDePage.theme(t), theme);
        await page.selectOption('.bdp-prefs select', langue);
        for (const route of routes) {
          ou = `${profil} ${route || 'accueil'} ${langue} ${theme} ${largeur}`;
          await page.evaluate(async r => { history.replaceState(null, '', '#/' + r); await rendre(); }, route);
          await page.waitForLoadState('networkidle'); ecrans++;
          // tous les volets dépliés, pour contrôler aussi les formulaires
          await page.evaluate(() => document.querySelectorAll('details').forEach(d => { d.open = true; }));
          if (route === 'appel/cartes') { await page.selectOption('#vue select[aria-label]', { index: 1 }); await page.waitForSelector('.qr'); }
          const d = await page.evaluate(() => {
            const fixes = [...document.querySelectorAll('body *')].filter(x => ['fixed', 'sticky'].includes(getComputedStyle(x).position) && x.getBoundingClientRect().width > 0 && getComputedStyle(x).visibility !== 'hidden' && getComputedStyle(x).pointerEvents !== 'none');
            const chocs = [];
            fixes.forEach((a, i) => fixes.slice(i + 1).forEach(b => { if (a.contains(b) || b.contains(a)) return; const r = a.getBoundingClientRect(), q = b.getBoundingClientRect(); if (r.left < q.right && q.left < r.right && r.top < q.bottom && q.top < r.bottom) chocs.push(a.className + ' / ' + b.className); }));
            return { deborde: document.documentElement.scrollWidth - innerWidth, chocs, dir: document.documentElement.dir, sale: /undefined|\bnull\b|NaN|err_|\[object/.test(document.querySelector('main').innerText), vide: !document.querySelector('main').innerText.trim() };
          });
          if (d.deborde > 0 || d.chocs.length || d.sale || d.vide || d.dir !== (langue === 'ar' ? 'rtl' : 'ltr')) problemes.push(`${ou} : ${JSON.stringify(d)}`);
          if (process.env.CAPTURES && langue === 'ar' && theme === 'dark' && largeur === 390 && route === `eleve/${eleve}` && profil === 'direction') await page.screenshot({ path: process.env.CAPTURES + '/dossier-ar.png', fullPage: true });
          if (process.env.CAPTURES && langue === 'fr' && theme === 'light' && largeur === 1280 && route === 'eleves' && profil === 'demoBureau') await page.screenshot({ path: process.env.CAPTURES + '/eleves.png' });
          if (process.env.CAPTURES && langue === 'fr' && theme === 'light' && largeur === 390 && route === `frais/${eleve}` && profil === 'direction') await page.screenshot({ path: process.env.CAPTURES + '/frais.png', fullPage: true });
          if (process.env.CAPTURES && langue === 'ar' && theme === 'light' && largeur === 390 && route === '' && profil === 'demoParent') await page.screenshot({ path: process.env.CAPTURES + '/parent-ar.png', fullPage: true });
          if (process.env.CAPTURES && langue === 'fr' && theme === 'light' && largeur === 1280 && route === 'statistiques' && profil === 'demoBureau') await page.screenshot({ path: process.env.CAPTURES + '/statistiques.png', fullPage: true });
          if (process.env.CAPTURES && langue === 'ar' && theme === 'light' && largeur === 1280 && route === `bulletins/${eleve}_${periode}` && profil === 'direction') await page.screenshot({ path: process.env.CAPTURES + '/bulletin-ar.png' });
          if (process.env.CAPTURES && langue === 'fr' && theme === 'light' && largeur === 390 && route === `notes/e_${eval_}` && profil === 'direction') await page.screenshot({ path: process.env.CAPTURES + '/saisie.png' });
          if (process.env.CAPTURES && langue === 'fr' && theme === 'light' && largeur === 390 && route === feuille && profil === 'direction') await page.screenshot({ path: process.env.CAPTURES + '/appel.png' });
          if (process.env.CAPTURES && langue === 'ar' && theme === 'light' && largeur === 1280 && route === 'emploi' && profil === 'demoBureau') await page.screenshot({ path: process.env.CAPTURES + '/emploi-ar.png' });
          if (process.env.CAPTURES && langue === 'fr' && theme === 'light' && largeur === 1280 && route === 'appel/cartes' && profil === 'direction') await page.screenshot({ path: process.env.CAPTURES + '/cartes.png' });
          if (process.env.CAPTURES && langue === 'fr' && theme === 'light' && largeur === 390 && profil === 'visiteur' && !route) await page.screenshot({ path: process.env.CAPTURES + '/connexion.png' });
        }
      }
      await page.close();
    }
  }
  await navigateur.close(); s.arreter();
  const u = [...new Set(problemes)];
  console.log(`${ecrans} écrans, ${u.length} problème(s)`); u.slice(0, 30).forEach(x => console.log(x));
  process.exit(u.length ? 1 : 0);
})().catch(x => { console.error(x); process.exit(1); });
