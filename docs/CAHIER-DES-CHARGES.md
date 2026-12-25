# Nibras / نبراس : cahier des charges (cadrage)

Version 1, 25/12/2026. Document à valider par le propriétaire avant le développement du socle. Les points marqués **[Q n]** attendent une réponse (voir § 15) ; la valeur écrite à côté est la proposition appliquée à défaut.

## 1. Produit

Application de gestion pour les écoles privées : maternelle, primaire, collège (moyen), lycée (secondaire). Une école = un client = un espace isolé. PHP / MySQL multisite (modèle Mahd et Sijil), servie sur `https://nibras.jawladev.com/`, installable (PWA) et sur Android (TWA). Interface en français (source), anglais et arabe (droite à gauche), thème clair et sombre.

**Distincte de Siraj** (soutien scolaire : séances et paiements courts). Nibras gère une scolarité complète : année scolaire, classes, programme, notes, bulletins, frais annuels. Nom, dépôt et clé de console propres.

**Hors v1** : paiement en ligne, comptabilité générale, paie, transport et cantine (hors lignes de frais), cours en ligne, compte élève, messagerie libre, application iOS.

## 2. Profils et droits

Accès par rôle, contrôlé **par le serveur** à chaque appel. L'écran ne fait que masquer.

| Donnée / action | Direction | Secrétariat | Enseignant | Comptable | Parent |
|---|---|---|---|---|---|
| Réglages de l'école, comptes | oui | non | non | non | non |
| Élèves : identité, inscription | oui | oui | ses classes : nom, photo facultative | nom, classe, responsable | ses enfants |
| Santé / consignes (allergie, PAI) | oui | oui | consigne utile seulement | non | ses enfants |
| Classes, matières, emploi du temps | oui | oui | lecture | non | ses enfants |
| Présences | oui | saisie, justification | saisie (ses séances) | non | ses enfants |
| Notes | oui, validation | lecture | saisie (ses matières) | non | après publication |
| Bulletins | publication | impression | appréciation de matière | non | après publication |
| Frais, règlements, reçus | oui | encaissement | non | oui | ses reçus et échéances |
| Annonces | oui | oui | à ses classes | rappels de paiement | lecture |
| Journal des accès, export, suppression | oui | non | non | non | non |
| Statistiques | oui | partielles | ses classes | financières | non |

Un enseignant peut aussi être parent : un compte, deux rôles, bascule explicite. **Éditeur** (JawlaDev) : console distincte, clients et licences, aucune donnée d'élève.

## 3. Métiers et règles

### 3.1 Année scolaire et structure
- Une année active (ex. 2026-2027), les précédentes en lecture seule.
- Cycle → niveau → classe (effectif maximal, salle de rattachement, professeur principal).
- Matières par niveau, avec coefficient et volume horaire hebdomadaire.
- Passage d'année : assistant (admis, redouble, quitte), rien n'est effacé.

### 3.2 Élèves et dossiers
- Matricule interne, nom et prénom (écriture latine et arabe), sexe, date de naissance, classe, régime, date d'entrée et de sortie.
- Responsables (1 à 4) : lien, téléphone, e-mail, droit de récupération de l'enfant, payeur.
- Pièces jointes facultatives, hors du dossier web, types et taille limités.
- Santé : seulement allergies et consignes utiles à la sécurité de l'enfant. Aucun autre renseignement médical.
- États : préinscrit, inscrit, sorti, archivé. Import par fichier CSV avec aperçu et rapport d'erreurs.

### 3.3 Enseignants
Identité, contact professionnel, matières, classes, disponibilités, heures hebdomadaires. Pas de paie en v1.

### 3.4 Emploi du temps
- Grille hebdomadaire ; jours de classe réglables (**[Q4]**, proposé : dimanche à jeudi), semaines identiques en v1.
- Brique `agenda` de `lib` (`Creneaux.php`, `agenda.js`) : créneau `[début, fin[`.
- Refus par le serveur, dans une transaction : enseignant, salle ou classe déjà pris. Alerte simple : enseignant hors disponibilité, volume horaire dépassé.
- Vues par classe, enseignant, salle ; impression.
- Pas de génération automatique en v1 : saisie assistée avec signalement des conflits.

### 3.5 Présences et absences
- Appel par séance (collège, lycée) ou par demi-journée (maternelle, primaire), réglable par cycle.
- États : présent (par défaut), absent, retard (minutes), sorti plus tôt. Justification : motif, pièce facultative.
- Appel sur téléphone, avec ou sans QR : la carte QR porte un identifiant aléatoire révocable, **aucune donnée personnelle**.
- Appel modifiable le jour même par l'enseignant, ensuite par la direction ou le secrétariat, avec trace.
- Avis au parent : dans l'espace parents, et message prérédigé WhatsApp ou e-mail que l'école envoie elle-même.

### 3.6 Notes et bulletins
- Périodes réglables (**[Q5]**, proposé : 3 trimestres).
- Barème réglable par cycle (proposé : /10 au primaire, /20 au collège et au lycée ; maternelle : appréciations sans note).
- Types d'évaluation réglables avec poids (**[Q6]**, proposé : contrôle continu 1, devoir 1, composition 2).
- Moyenne de matière = Σ(note × poids) / Σ poids des évaluations notées.
- Moyenne générale = Σ(moyenne de matière × coefficient) / Σ coefficients des matières notées.
- Absent justifié : évaluation exclue (ou rattrapage). Absent non justifié : réglable (proposé : exclue, signalée à la direction). Note vide ≠ zéro.
- Arrondi à 2 décimales à l'affichage final seulement. Rang facultatif, désactivé par défaut.
- Circuit : brouillon → saisi par l'enseignant → validé par la direction → publié aux parents. Après publication, toute correction est tracée et le bulletin réédité porte une nouvelle date.
- Appréciations par matière et générale, mentions à seuils réglables.
- Bulletin PDF / impression en FR, AR ou bilingue (**[Q7]**).

### 3.7 Frais de scolarité
- Grilles saisies par l'école (inscription, scolarité, transport, cantine, autres). **Aucun montant proposé par Nibras.**
- Échéancier par élève (mensuel, trimestriel, annuel), remises avec motif (ex. fratrie), réservées à la direction.
- Règlements : espèces, chèque, virement ; paiement partiel imputé sur l'échéance la plus ancienne.
- Reçu numéroté sans trou par école et par année, attribué dans une transaction. Un reçu ne se modifie ni ne se supprime : il s'annule avec motif, le numéro reste.
- Impayés : liste, ancienneté, rappel prérédigé. Aucune sanction automatique sur l'élève (notes et bulletins jamais bloqués par l'application).
- Monnaie réglable (**[Q3]**, proposé : DA), montants en entiers de la plus petite unité, jamais en flottants.

### 3.8 Espace parents
Un compte par responsable, relié à ses enfants seulement. Emploi du temps, présences, notes et bulletins publiés, échéances et reçus, annonces, justification d'absence. Invitation par lien à usage unique (**[Q8]**) ; jamais de mot de passe envoyé.

### 3.9 Communication
Annonces (école, niveau, classe) avec accusé de lecture ; rappels WhatsApp (`wa.me`, texte prérempli, envoyé à la main) et e-mail. Aucun envoi automatique de masse en v1. Le message ne contient ni note ni donnée de santé.

### 3.10 Statistiques
Effectifs et taux de remplissage, absentéisme par classe, moyennes par classe et matière, encaissements et impayés. Agrégats sur l'écran, sans export nominatif hors direction.

## 4. Écrans

| Zone | Écrans |
|---|---|
| Public | connexion (code école détecté), mot de passe oublié, lien « Pas encore client ? Essayer gratuitement » vers la vitrine, confidentialité |
| Direction | tableau de bord, élèves, dossier, classes, matières, enseignants, emploi du temps, présences, notes (validation), bulletins, frais, annonces, statistiques, comptes, réglages, sauvegardes, journal |
| Secrétariat | élèves, inscriptions, présences, emploi du temps, encaissement, annonces, impression |
| Enseignant | ma journée, appel, saisie des notes, appréciations, mes classes, annonces |
| Comptable | échéanciers, règlements, reçus, impayés, rappels, exports financiers |
| Parent | mes enfants, suivi, bulletins, paiements, annonces |
| Tous | aide et « ? », Naïm, langue, thème, installer, nouveautés |
| Éditeur | clients, licences, évaluations, support journalisé (console distincte) |

Cible mobile 390 px pour l'appel, la saisie des notes et l'espace parents.

## 5. Modèle de données (multisite)

Une base partagée, chaque table métier porte `ecole_id`. Toute requête passe par une couche qui impose ce filtre ; les clés étrangères composées `(ecole_id, id)` empêchent de relier deux écoles. Un test d'isolation tente, pour chaque route, de lire et d'écrire dans une autre école.

| Domaine | Tables principales |
|---|---|
| Plateforme | `ecoles`, `ms_sites` (statut, essai, licence), `ms_config`, `ms_audit` |
| Comptes | `utilisateurs`, `roles_utilisateur`, `invitations`, `sessions`, `tentatives_connexion` |
| Structure | `annees`, `periodes`, `cycles`, `niveaux`, `classes`, `matieres`, `matieres_niveau`, `salles` |
| Personnes | `eleves`, `responsables`, `eleve_responsable`, `inscriptions`, `enseignants`, `affectations`, `pieces` |
| Temps | `creneaux`, `seances`, `presences`, `justifications` |
| Évaluation | `types_evaluation`, `evaluations`, `notes`, `appreciations`, `bulletins` (copie figée à la publication) |
| Finances | `grilles_frais`, `echeances`, `reglements`, `imputations`, `recus`, `compteurs` |
| Communication | `annonces`, `lectures` |
| Conformité | `journal_acces`, `demandes_donnees` |

États de licence repris de Mahd : essai, actif, grâce (lecture seule), suspendu.

## 6. Protection des données d'enfants

- **Minimum** : aucun champ sans usage. Photo facultative et désactivée par défaut. Pas de numéro d'identité nationale en v1.
- **Accès par rôle** (§ 2), vérifié côté serveur, couvert par des tests.
- **Journal des accès** aux dossiers : qui, quand, quel élève, quelle action. Consultable par la direction, non modifiable, gardé 12 mois (**[Q10]**).
- **Export** complet d'un élève ou de l'école ; **suppression** à la demande de l'établissement avec confirmation forte, sauvegarde préalable et trace. Les pièces comptables légales sont conservées et le reste anonymisé.
- **Sécurité** : HTTPS, mots de passe hachés (`password_hash`), sessions `HttpOnly` / `Secure` / `SameSite`, jeton anti-CSRF, requêtes préparées, limite de tentatives, double authentification pour l'éditeur et proposée à la direction, CSP sans script externe, pièces servies après contrôle des droits, sauvegardes chiffrées.
- **Aucune donnée réelle** dans le dépôt, la démo, les captures ou le kit. Aucun traceur ni service tiers ; Naïm ne reçoit que la question tapée et `naim-kb.json` ne contient que l'aide.
- **Support éditeur** : accès à un espace seulement sur demande de l'école, limité dans le temps et journalisé.
- **Cadre légal** : en Algérie, loi n° 18-07 sur les données personnelles (déclaration ou autorisation auprès de l'ANPDP, consentement du représentant légal pour un mineur, transfert hors du pays encadré). À faire vérifier par un juriste, avec le lieu d'hébergement (**[Q9]**). Nibras n'affirme aucune conformité tant que ce n'est pas fait.

## 7. Réutilisation de `lib` (copie telle quelle, jamais recodée)

| Brique | Usage |
|---|---|
| `basdepage` | pied de page, langue, thème |
| `boutoninstaller` + `sw.js` | installation PWA |
| `naim` 1.3.0 | aide, avec `naim-kb.json` |
| `themedynamique` | fêtes, interrupteur `themedynamique.json`, mode `travail` |
| `sauvegardes` | cœur commun + adaptateur Nibras ; routes signées, pas de programmateur local |
| `multisite` | détection de l'école, pastille d'espace, garde de restauration |
| `comptespreme/php-mysql` | console éditeur, licences, évaluations, support |
| `briquedemo` | démo « École Démo » avec rôles (`demo`, `demo-secretaire`, `demo-prof`, `demo-parent`, et comptable à ajouter à la graine) ; envoyée après inscription sur la vitrine, sans accès public |
| `agenda` 1.0.0 | conflits d'emploi du temps |
| `blocversion` | carte « Version » des réglages |
| `hebergement` | déploiement FTPS et `.htaccess` |

Écartées : briques Apps Script (`_output`, `_xerox`), `banchy`, `_autodetect*`, `kitentreprise` (le kit commercial de Nibras suit la règle « kitcom »). Boutons flottants : jamais de superposition (Naïm en bas à gauche, pied de page en bas à droite).

## 8. Échange avec la console JawlaDev (signé)

Contrat `docs/reference/API-ADMIN-APPS.md`, clé propre à Nibras (≥ 32 caractères, secret d'hébergement, jamais dans le dépôt).

- `GET /jawla-admin/v1/ping` et `/clients` : nom de l'école, e-mail professionnel du responsable ou `null`, licence, nombre d'utilisateurs, modules. **Jamais** d'élève, de parent ni de note.
- `POST /evaluation` et `/licence` : idempotentes (`X-JD-Idem`), aucune suppression, aucun mot de passe.
- Sauvegardes (`docs/reference/SAUVEGARDES-MULTISITES.md`) : liste, lancement, téléchargement à lien unique, restauration d'un seul espace.
- En-têtes `X-JD-Time` (±120 s), `X-JD-Nonce` (usage unique), `X-JD-Sig` (HMAC-SHA256), HTTPS, `no-store`.

Contrat vitrine : `version.json`, `icon-512.png`, `nouveautes.json`, `naim-kb.json` à la racine, version `AAAA.MM.JJ.n`.

## 9. Android

TWA Bubblewrap, paquet `com.jawladev.nibras`. Détail : `docs/PLAN-ANDROID.md`.

## 10. Langues et accessibilité

Textes dans un dictionnaire unique fr / en / ar, test « aucune traduction manquante ». Mise en page en propriétés logiques (`inline-start`, `inline-end`) pour l'arabe. Dates et nombres selon la langue, chiffres 0-9 en arabe (usage algérien). Contraste WCAG AA en clair et en sombre.

## 11. Technique

PHP 8 sans cadre lourd, MySQL InnoDB utf8mb4, JavaScript sans dépendance. Migrations numérotées. Déploiement FTPS par GitHub Actions avec sauvegarde préalable. Tests : PHP (règles de moyenne, reçus, conflits, isolation, droits, signature) et Playwright (tous les profils, 3 langues, 2 thèmes, 390 px, zéro erreur JavaScript). La facturation GitHub Actions bloque aujourd'hui d'autres dépôts du compte : à régler avant le premier déploiement.

## 12. Lots

| Lot | Contenu | Fini quand |
|---|---|---|
| 0 | Cadrage (ce document, maquette, plan Android) | accord du propriétaire |
| 1 | Socle : multisite, comptes et rôles, briques, déploiement, contrat vitrine, console signée, sauvegardes | isolation et signature testées |
| 2 | Structure, élèves, responsables, enseignants, import, journal, démo « École Démo » | démo utilisable |
| 3 | Emploi du temps et présences (appel, QR) | conflits refusés, appel à 390 px |
| 4 | Notes et bulletins | calculs testés sur des cas validés par le propriétaire |
| 5 | Frais, reçus, impayés | numérotation sans trou sous concurrence |
| 6 | Espace parents, annonces, statistiques | parcours parent complet |
| 7 | Aide, `naim-kb.json`, kit commercial, APK de test | « prête pour la vitrine » |

## 13. Offres et prix

Saisis par le propriétaire dans la console. Aucun prix, offre ni identité de société inventé ici.

## 14. Risques

- Règles de notation différentes d'une école à l'autre : tout est réglable, à éprouver sur un bulletin réel **anonymisé**, lu en conversation et jamais mis au dépôt.
- Données d'enfants : une fuite est irréversible ; isolation et droits sont testés avant toute fonction.
- Périmètre large : chaque lot livre quelque chose d'utilisable.

## 15. Questions au propriétaire

1. Quels cycles pour la première version (maternelle, primaire, moyen, secondaire) ? Proposé : primaire, moyen, secondaire ; maternelle avec appréciations.
2. Avez-vous une première école intéressée, et de quel cycle ?
3. Pays et monnaie de départ : Algérie et DA ?
4. Jours de classe : dimanche à jeudi ?
5. Périodes : 3 trimestres ?
6. Barèmes et poids des évaluations (§ 3.6) corrects ? Une école peut-elle les changer seule ?
7. Bulletin en français, en arabe ou bilingue ? Un modèle officiel à respecter ?
8. Invitation des parents par e-mail, lien WhatsApp ou fiche imprimée avec code ? Tous les parents n'ont pas d'e-mail.
9. Hébergement des données des élèves : même hébergeur que les autres applications ? Dans quel pays ?
10. Durée de conservation du journal (12 mois proposés) et des dossiers des élèves sortis ?
11. Paiement en ligne des parents : hors v1, d'accord ?
12. Offres : par école, par tranche d'élèves ? (les montants restent saisis par vous)
