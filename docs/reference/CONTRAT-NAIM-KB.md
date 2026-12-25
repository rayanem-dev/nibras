# Contrat `naim-kb.json` (à transmettre aux sessions des applications)

Chaque application publie son **aide publique** (aide intégrée, manuel utilisateur, questions fréquentes) dans un fichier unique, **généré automatiquement à partir de la source de l'aide** (jamais recopié à la main), à l'adresse fixe :

`https://<nom>.jawladev.com/naim-kb.json`   (`<nom>` = `siraj`, `sijil`, `darsy`, `horeca`, `boutika`, `pompa`, `insaat`, `mahd`, `domino`)

Naïm relit chaque jour `https://<nom>.jawladev.com/version.json` ; quand `version` change, il relit `naim-kb.json`. Un passage supprimé de la source disparaît de la base de Naïm au passage suivant. Rien à configurer côté Naïm : il suffit de publier le fichier avec la même version que `version.json`.

## Format

```json
{
  "schema": 1,
  "appli": "sijil",
  "version": "3.54.0",
  "passages": [
    {
      "id": "pointage-saisir",
      "langue": "fr",
      "titre": "Comment saisir un pointage ?",
      "texte": "Ouvrez « Pointage », choisissez la personne puis la date, cochez Présent ou Absent et enregistrez.",
      "url": "#/aide/pointage-saisir",
      "audience": "utilisateur"
    }
  ]
}
```

| Champ | Règle |
|---|---|
| `schema` | `1` |
| `appli` | identifiant de l'application (liste ci-dessus) |
| `version` | **identique** à `version.json` au moment de la publication |
| `id` | `[a-z0-9][a-z0-9._-]{1,79}`, **stable** d'une version à l'autre (c'est la clé de mise à jour), le même `id` existe dans chaque langue |
| `langue` | `fr`, `en` ou `ar` (une entrée par langue ; viser les trois) |
| `titre` | 3 à 120 caractères ; pour une question fréquente, la question elle-même |
| `texte` | 40 à 1200 caractères, **texte brut** (ni HTML ni Markdown ni adresse), une seule idée par passage, compréhensible seul (pas de « voir ci-dessus ») ; découper les longues pages |
| `url` | page de l'aide ou du manuel qui contient ce passage : relative à la racine de l'application (`#/aide/x`, `aide.html#x`) ou absolue sur `https://<nom>.jawladev.com/` ; rien d'autre n'est accepté (jamais `github.io`, `raw.githubusercontent.com`) |
| `audience` | **obligatoire** : `utilisateur` (employé, élève, client final…) ou `responsable` (responsable de l'entreprise cliente : réglages de son propre compte). Tout autre mot (`editeur`, `interne`…) est rejeté |

Limites : 600 passages et 400 Ko au plus par application.

## Ce qui ne doit JAMAIS figurer dans le fichier
Chapitres « éditeur » / « console de l'éditeur » / « compte suprême » / « pour l'éditeur » ; prix non publiés, tarifs, remises ; noms de clients ou de personnes réelles ; adresses e-mail autres que `<nom>@jawladev.com` / `contact@jawladev.com` ; numéros de téléphone ; adresses GitHub ; identifiants, mots de passe, jetons, URL d'API internes. Naïm filtre aussi de son côté (liste dans `config/interdits.json`) et **rejette le passage** concerné, mais la règle commence chez vous : ne publiez pas ces chapitres.

## Pourquoi `url` compte
Chaque réponse de Naïm est un passage affiché tel quel avec un lien « Lire la suite » vers cette adresse : elle doit mener à l'endroit exact (ancre) de l'aide ou du manuel.

## En-têtes
`Content-Type: application/json; charset=utf-8`, `Cache-Control: no-cache` (même règle que `version.json`). Pas de CORS nécessaire (lecture côté serveur).

## Intégration du bouton Naïm (à faire par chaque session d'application après la livraison de la brique)
Copier `naim.js` de `rayanem-dev/lib/naim/` et appeler `Naim.monter({ app: '<nom>' })` (voir `lib/naim/README.md`). La langue et le thème sont repris de `basdepage`.

## Questions préremplies (demande à la vitrine)
Quand Naïm n'a pas la réponse, il ouvre `https://jawladev.com/?naim=<question encodée>#contact/<nom>` ou un `mailto:`. La session de la vitrine doit préremplir le champ message du formulaire avec le paramètre `naim` s'il est présent (300 caractères au plus, affiché tel quel, jamais interprété).
