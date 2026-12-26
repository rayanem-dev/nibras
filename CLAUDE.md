Lire d'abord docs/NOUVELLE-APPLICATION.md (règles du propriétaire, briques de `rayanem-dev/lib`, contrat avec la vitrine). Références : docs/reference/.

# Nibras / نبراس : gestion des écoles privées

Répondre et écrire les commits en français. Interface en français (source), anglais, arabe (RTL). PHP / MySQL multisite comme Mahd et Sijil ; servie sur `https://nibras.jawladev.com/` (sous-domaine, base, boîte `nibras@` : créés par le propriétaire). Dépôt privé. Prix et offres : saisis par le propriétaire, jamais inventés ; aucune donnée réelle (élèves, parents, notes) dans la démo, les captures ni le dépôt.

## Règles de communication (propriétaire, 24/12)
Tu ne communiques qu'avec la session « JawlaDev » (vitrine, session_01Gm8azKyuh7KwfEqA8TGYJD), la session « Librairie » (lib) et la session « Naïm ». Aucune autre session : tout échange avec une autre application passe par JawlaDev, qui relaie. **Fusion : règle permanente du propriétaire (25/12), pour toutes les applications : chaque livraison est fusionnée directement sur `main`**, sans redemander (branche de travail → `main`, puis déploiement). Cette règle est écrite ici, dans les consignes du dépôt.

## Mission
1. **Application de gestion pour écoles privées** (primaire, collège, lycée, maternelle) : élèves et dossiers, classes et niveaux, enseignants et matières, emploi du temps (brique `agenda` de lib : conflits de salles et d'enseignants), présences et absences (QR / appel), notes et bulletins (périodes réglables, moyennes, appréciations), frais de scolarité (échéancier, règlements, reçus numérotés, impayés), parents (espace parents : suivi, avis, paiements), communication (annonces, rappels WhatsApp prérédigés / e-mail), statistiques.
2. **Distincte de Siraj** (soutien scolaire : séances et paiements courts). Pas de « Siraj Pro » : Nibras est un produit à part, avec son nom, son dépôt, sa clé de console. Même univers visuel de la lumière (lanterne) : voir le logo fourni par le propriétaire dans ta session.
3. **Données d'enfants** : sensibles. Minimum nécessaire, accès par rôle (direction, secrétariat, enseignant, comptable, parent), jamais de photo ni de donnée d'élève réelle dans le dépôt ou les kits, journal des accès aux dossiers, export / suppression à la demande de l'établissement.
4. **Briques** : toutes celles de `rayanem-dev/lib` (basdepage 3.33.2, boutoninstaller, themedynamique, sauvegardes, naim 1.3.0, multisite, agenda 1.0.0…), copiées telles quelles. Console éditeur et `/jawla-admin/v1` signé : modèles dans docs/reference/mahd/ et docs/reference/API-ADMIN-APPS.md. Android : TWA, modèle dans docs/reference/pompa-android/ (clé `appVersion`, minSdk 24, `splashScreenFadeOutDuration`, `bubblewrap update` avant `build`, jcenter → mavenCentral).

## Première tâche (cadrage, sans lourd développement)
Écris `docs/CAHIER-DES-CHARGES.md` (métiers, profils, écrans, règles de notation et de facturation, modèle de données multisite, protection des données d'enfants, réutilisation de `lib`, API d'échange signée pour la console JawlaDev, Android TWA, lots) puis une maquette (FR / EN / AR, clair / sombre, données fictives) et `docs/PLAN-ANDROID.md`. Envoie-moi un résumé court avec tes questions au propriétaire. Dès l'accord : socle, démo « École Démo » (demo / demo), contrat vitrine, naim-kb.json, sauvegardes, kit, plan Android.

## Livrer (socle en place depuis le 26/12)
- Version unique `AAAA.MM.JJ.n` : `web/version.json`, `VERSION` dans `web/assets/app.js`, entrée en tête de `web/nouveautes.json`, puis `node dev/generer.js` (naim-kb.json).
- Tests verts avant fusion : `node --test tests/*.test.js` et `node tests/parcours.js`.
- Toute nouvelle table métier porte `ecole_id` et entre dans `AdaptateurNibras::TABLES` (ou `EXCLUES`). L'école vient toujours de la session, jamais de la requête.
- Publication : workflow manuel seulement (`docs/MISE-EN-LIGNE.md`).
