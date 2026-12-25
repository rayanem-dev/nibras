# API d'administration des applications (contrat v1, lecture seule)

La console `https://jawladev.com/admin` (onglet « Clients & licences ») lit les clients et les licences de chaque application multisite.
**L'application reste la source de vérité et garde son propre super admin** (on ne le supprime pas) : la console ne fait que lire (v1).
Exemple de référence exécutable : `docs/exemples/app-admin-mock.php` (vérifie la signature, l'heure, le rejeu ; à adapter : lire SA base).

## Adresse
`GET https://<nom>.jawladev.com/jawla-admin/v1/clients` (et `/jawla-admin/v1/ping`). Une application sans multisite (Domino) n'est pas concernée.

## Authentification (obligatoire, sinon 401 sans détail)
Clé secrète propre à chaque application (≥ 32 caractères aléatoires, stockée dans le secret de l'application, **jamais dans un dépôt**). Le propriétaire la colle aussi dans la console (carte de l'application → « Connecter » ; chiffrée, jamais réaffichée).
En-têtes envoyés par la console :
- `X-JD-Time` : heure Unix (tolérance ±120 s) ;
- `X-JD-Nonce` : 16 à 64 caractères hexadécimaux, **à usage unique** (garder les nonces 5 minutes, refuser un rejeu) ;
- `X-JD-Sig` : `hex(HMAC-SHA256(clé, METHODE + "\n" + chemin_reçu + "\n" + heure + "\n" + nonce + "\n" + sha256_hex(corps)))`, le chemin étant celui de la requête (sans domaine), comparé avec `hash_equals`.
Règles : HTTPS seulement ; aucune redirection ; réponse `Cache-Control: no-store` ; pas de CORS (appel serveur à serveur) ; limite de débit (ex. 30 appels / minute) ; journaliser l'appel (date, résultat), jamais la clé.

## Réponse `/clients` (JSON)
```json
{"api":1,"app":"sijil","version":"3.54.0","generated":"2026-12-04T10:00:00+01:00","clients":[
 {"id":"c1","nom":"Société Démo","contact_email":null,
  "licence":{"type":"annuel","debut":"2026-05-18","fin":"2027-05-18","statut":"actif"},
  "utilisateurs":12,"limite_utilisateurs":50,"modules":["facturation"],
  "cree":"2026-05-18","derniere_connexion":"2026-12-03T08:12:00+01:00"}]}
```
- `licence.type` : `essai` | `mensuel` | `annuel` | `gratuit` | `autre`.
- `licence.statut` : `actif` | `essai` | `grace` | `lecture_seule` | `suspendu` | `expire` | `archive` (le statut réel appliqué par l'application, pas une estimation).
- Dates `AAAA-MM-JJ` (`fin: null` si illimitée) ; `utilisateurs` / `limite_utilisateurs` : entiers ou `null`.
- **Données minimales** : nom de l'entreprise ou de l'école ; `contact_email` seulement l'adresse professionnelle du responsable (ou `null`) ; **jamais** de mot de passe, de hash, de données métier, de liste d'utilisateurs ni de donnée personnelle d'élève, d'agent ou de client final.
- Maximum 2000 clients (pagination plus tard si besoin). Tout champ inconnu est ignoré par la console.

## Erreurs
`401` signature / heure / rejeu ; `404` route absente ; `503` clé non configurée. Corps `{"ok":false,"err":"…"}` sans détail sensible.

## Actions (contrat v2, à développer par chaque application)
Même signature, mêmes en-têtes, même clé que la v1. `POST` avec corps JSON (le corps entre dans la signature). Réponse `{"ok":true,"client":{…comme dans /clients…}}` ou `{"ok":false,"err":"code"}`.
En plus : en-tête **`X-JD-Idem`** (identifiant unique de l'action, 16 à 64 hexadécimaux) : l'application l'enregistre et, si elle le revoit, renvoie le résultat déjà obtenu sans rien refaire (aucune double création, aucune double prolongation).

| Route | Corps | Effet |
|---|---|---|
| `POST /jawla-admin/v1/evaluation` | `{"nom","contact_email","jours"}` (jours 1 à 60) | crée l'entreprise / l'école d'essai (licence `essai`, fin = aujourd'hui + jours) avec son compte administrateur ; l'application envoie elle-même l'e-mail d'invitation (lien pour choisir le mot de passe : **jamais de mot de passe dans la réponse**) |
| `POST /jawla-admin/v1/licence` | `{"id","action":"prolonger","jours":N}` ou `{"id","action":"fin","date":"AAAA-MM-JJ"}` | repousse la fin |
| idem | `{"id","action":"suspendre"}` / `{"action":"reactiver"}` | suspend (lecture seule ou blocage, selon l'application) / rétablit |
| idem | `{"id","action":"convertir","type":"mensuel"\|"annuel","fin":"AAAA-MM-JJ","limite_utilisateurs":N}` | passe d'essai à licence payante |

Règles : une action ne touche **qu'un client** ; **aucune suppression** de client ni de donnée ; aucune lecture de données métier ; l'ancien super admin de l'application continue de tout pouvoir faire et reste la source de vérité ; chaque action est journalisée dans l'application (date, action, client, `X-JD-Idem`) ; erreurs : `400` corps invalide, `404` client inconnu, `409` action impossible (ex. convertir un client déjà payant), `422` valeur refusée. La console, de son côté, exige la double authentification, demande une confirmation, inscrit chaque action dans son journal et relit `/clients` après.

## Plus tard
Accès support « à la place d'un utilisateur » par lien à usage unique et de quelques secondes : après validation des actions ci-dessus.


## Champ facultatif `solo` de `GET /clients` (23/12)
Une application qui propose des comptes personnels gratuits (Sijil Solo) peut ajouter à la réponse `"solo": {"comptes": N, "actifs_30_jours": N, "plafond": N}` : **chiffres seulement**, aucun nom ni e-mail. Ce ne sont pas des clients : ils n'entrent pas dans la liste `clients`. La console les affiche sur la carte de l'application (« Solo : N compte(s) · N actif(s) en 30 j · plafond N ») et dans l'indicateur « Comptes Solo ». Champ absent = rien d'affiché.
